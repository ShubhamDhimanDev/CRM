<?php

use App\Models\User;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Actions\CancelBooking;
use App\Modules\Scheduling\Actions\CompleteJob;
use App\Modules\Scheduling\Actions\CreateBooking;
use App\Modules\Scheduling\Actions\RescheduleBooking;
use App\Modules\Scheduling\Data\BookingSlot;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Symfony\Component\Mailer\SentMessage;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);

    // The rules and texts a new install of the pack gets.
    $pack = app_path('Modules/Platform/Packs/mobile-service');
    foreach (require "{$pack}/booking_automation.php" as $rule) {
        $withParams = fn (array $items): array => array_map(fn (array $item): array => ['params' => [], ...$item], $items);
        AutomationRule::factory()->create([...$rule, 'conditions' => $withParams($rule['conditions']), 'steps' => $withParams($rule['steps'])]);
    }
    foreach (require "{$pack}/booking_templates.php" as $template) {
        MessageTemplate::factory()->create($template);
    }

    $this->technician = User::factory()->create(['name' => 'Tom Hill']);
    Technician::factory()->create(['user_id' => $this->technician->id]);
    $this->contact = Contact::factory()->create(['first_name' => 'Ada', 'email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $this->deal = Deal::factory()->for(Pipeline::factory()->withStages())->for($this->contact)->create();

    $this->book = fn (string $date, string $window = '09:00'): Booking => app(CreateBooking::class)->handle(null, $this->deal, new BookingSlot($this->technician->id, $date, $window));
    $this->sweepAt = function (string $utc): void {
        $this->travelTo(CarbonImmutable::parse($utc));
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->sent = fn (): array => CustomerMessage::query()->where('status', MessageStatus::Sent)->orderBy('id')->pluck('template_key')->all();
});

test('a booked job is confirmed at once and reminded of twice, each once', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    ($this->book)('2027-02-04');
    expect(($this->sent)())->toBe(['booking_confirmation']);

    ($this->sweepAt)('2027-02-02T21:59:00Z');
    expect(($this->sent)())->toHaveCount(1);

    ($this->sweepAt)('2027-02-02T22:00:30Z');
    ($this->sweepAt)('2027-02-02T22:01:30Z');
    expect(($this->sent)())->toBe(['booking_confirmation', 'booking_reminder_24h']);

    ($this->sweepAt)('2027-02-03T20:00:30Z');
    ($this->sweepAt)('2027-02-03T20:01:30Z');
    expect(($this->sent)())->toBe(['booking_confirmation', 'booking_reminder_24h', 'booking_reminder_2h']);

    $reminder = CustomerMessage::query()->where('template_key', 'booking_reminder_2h')->sole();
    expect($reminder->to_address)->toBe('ada@example.com')
        ->and($reminder->body)->toContain('Tom from')->not->toContain('{{')
        ->and($reminder->contact_id)->toBe($this->contact->id);
});

test('the reminders keep their distance to the job over a clock change', function () {
    // The clock goes back on Sunday 4 April; the job is on Monday at 09:00.
    $this->travelTo(CarbonImmutable::parse('2027-03-31T21:00:00Z'));
    $booking = ($this->book)('2027-04-05');

    expect($booking->starts_at->toIso8601String())->toBe('2027-04-04T23:00:00+00:00')
        ->and(ScheduledAction::query()->where('status', ScheduledActionStatus::Pending)->orderBy('due_at')->get()->map(fn (ScheduledAction $step): string => $step->due_at->toIso8601String())->all())
        ->toBe(['2027-04-03T23:00:00+00:00', '2027-04-04T21:00:00+00:00']);
});

test('a cancelled job sends no more reminders, only that it is cancelled', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $booking = ($this->book)('2027-02-04');
    app(CancelBooking::class)->handle(null, $booking, null);

    ($this->sweepAt)('2027-02-02T22:00:30Z');
    ($this->sweepAt)('2027-02-03T20:00:30Z');

    expect(($this->sent)())->toBe(['booking_confirmation', 'booking_cancelled'])
        ->and(ScheduledAction::query()->where('status', ScheduledActionStatus::Pending)->count())->toBe(0);
});

test('a moved job sends its reminders for the new time only', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $booking = ($this->book)('2027-02-04');
    app(RescheduleBooking::class)->handle(null, $booking, new BookingSlot($this->technician->id, '2027-02-10', '11:00'));
    expect(($this->sent)())->toBe(['booking_confirmation', 'booking_rescheduled']);

    ($this->sweepAt)('2027-02-02T22:00:30Z');
    ($this->sweepAt)('2027-02-03T20:00:30Z');
    expect(($this->sent)())->toHaveCount(2);

    ($this->sweepAt)('2027-02-09T00:00:30Z');
    ($this->sweepAt)('2027-02-09T22:00:30Z');
    expect(array_slice(($this->sent)(), 2))->toBe(['booking_reminder_24h', 'booking_reminder_2h'])
        ->and(CustomerMessage::query()->where('template_key', 'booking_reminder_24h')->sole()->body)->toContain('2027-02-10');
});

test('a job moved after its first reminder is reminded of again', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $booking = ($this->book)('2027-02-04');
    ($this->sweepAt)('2027-02-02T22:00:30Z');
    app(RescheduleBooking::class)->handle(null, $booking, new BookingSlot($this->technician->id, '2027-02-10', '09:00'));

    ($this->sweepAt)('2027-02-08T22:00:30Z');

    expect(CustomerMessage::query()->where('template_key', 'booking_reminder_24h')->where('status', MessageStatus::Sent)->count())->toBe(2);
});

test('a job booked for the same day gets no reminder whose time is over', function () {
    // 08:00 in Sydney; the job is at 11:00.
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    ($this->book)('2027-02-01', '11:00');

    ($this->sweepAt)('2027-01-31T22:00:30Z');

    expect(($this->sent)())->toBe(['booking_confirmation', 'booking_reminder_2h']);
});

test('a completed job sends no reminder that was still to come', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-03T13:30:00Z'));
    $booking = ($this->book)('2027-02-04', '15:00');
    app(CompleteJob::class)->handle(null, $booking, null);

    ($this->sweepAt)('2027-02-04T02:00:30Z');

    expect(($this->sent)())->toBe(['booking_confirmation']);
});

test('a customer without an address gets nothing and stops nothing', function () {
    $this->contact->update(['email' => null, 'email_normalized' => null]);
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    ($this->book)('2027-02-04');

    ($this->sweepAt)('2027-02-02T22:00:30Z');

    expect(CustomerMessage::query()->count())->toBe(0);
});

test('the technician hears of a new, moved, reassigned and cancelled job', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $other = User::factory()->create(['name' => 'Olga']);
    Technician::factory()->create(['user_id' => $other->id]);
    foreach ([$this->technician, $other] as $user) {
        $user->assignRole(roleWithPermissions(['scheduling.booking.view.own']));
    }
    $titles = fn (User $user): array => DatabaseNotification::query()->where('notifiable_id', $user->id)->orderBy('created_at')->get()->map(fn (DatabaseNotification $note): string => $note->data['title'])->all();

    $booking = ($this->book)('2027-02-04');
    $this->travel(1)->minutes();
    $booking = app(RescheduleBooking::class)->handle(null, $booking, new BookingSlot($this->technician->id, '2027-02-04', '11:00'));
    $this->travel(1)->minutes();
    $booking = app(RescheduleBooking::class)->handle(null, $booking, new BookingSlot($other->id, '2027-02-04', '11:00'));
    $this->travel(1)->minutes();
    app(CancelBooking::class)->handle($this->technician, $booking, null);

    expect($titles($this->technician))->toBe(['New job for you', 'Your job was moved', 'Your job was given to Olga'])
        ->and($titles($other))->toBe(['New job for you', 'Job cancelled']);
});

test('technicians get the jobs of the next day in the evening, once', function () {
    $this->technician->assignRole(roleWithPermissions(['scheduling.booking.view.own']));
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    ($this->book)('2027-02-02');
    ($this->book)('2027-02-03');
    $lists = fn (): array => app('mailer')->getSymfonyTransport()->messages()
        ->map(fn (SentMessage $mail): string => (string) $mail->getOriginalMessage()->getSubject())
        ->filter(fn (string $subject): bool => str_contains($subject, 'You have'))->values()->all();

    ($this->sweepAt)('2027-01-31T21:00:30Z');
    ($this->sweepAt)('2027-02-01T05:59:30Z');
    expect($lists())->toHaveCount(0);

    ($this->sweepAt)('2027-02-01T06:00:30Z');
    ($this->sweepAt)('2027-02-01T06:01:30Z');

    expect($lists())->toHaveCount(1)->and($lists()[0])->toContain('1 job');
});

test('the customer is not told when only the technician changes', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $other = Technician::factory()->create();
    $booking = ($this->book)('2027-02-04');

    app(RescheduleBooking::class)->handle(null, $booking, new BookingSlot($other->user_id, '2027-02-04', '09:00'));
    expect(($this->sent)())->toBe(['booking_confirmation']);

    ($this->sweepAt)('2027-02-02T22:00:30Z');
    expect(($this->sent)())->toBe(['booking_confirmation', 'booking_reminder_24h']);
});

test('a job cancelled after its time tells the customer nothing', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $booking = ($this->book)('2027-02-04');
    $this->travelTo(CarbonImmutable::parse('2027-02-05T00:00:00Z'));

    app(CancelBooking::class)->handle(null, $booking, null);

    expect(($this->sent)())->toBe(['booking_confirmation']);
});
