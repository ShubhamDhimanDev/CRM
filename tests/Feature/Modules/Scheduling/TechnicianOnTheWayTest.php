<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Actions\BookingTimeline;
use App\Modules\Scheduling\Actions\CancelBooking;
use App\Modules\Scheduling\Actions\CreateBooking;
use App\Modules\Scheduling\Actions\DispatchBooking;
use App\Modules\Scheduling\Actions\LeaveForJob;
use App\Modules\Scheduling\Actions\RescheduleBooking;
use App\Modules\Scheduling\Data\BookingSlot;
use App\Modules\Scheduling\Models\Technician;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);

    // The rules and texts a new install of the pack gets.
    $pack = app_path('Modules/Platform/Packs/mobile-service');
    $rules = collect(require "{$pack}/booking_automation.php");
    foreach (['scheduling.technician_on_the_way_notice', 'scheduling.booking_reminders'] as $key) {
        $rule = $rules->firstWhere('key', $key);
        AutomationRule::factory()->create([...$rule, 'conditions' => array_map(fn (array $condition): array => ['params' => [], ...$condition], $rule['conditions'])]);
    }
    foreach (require "{$pack}/booking_templates.php" as $template) {
        MessageTemplate::factory()->create($template);
    }

    $this->office = salesOffice();
    $this->technician = $this->office['technician'];
    $this->technician->update(['name' => 'Tom Hill']);
    Technician::query()->where('user_id', $this->technician->id)->existsOr(fn () => Technician::factory()->create(['user_id' => $this->technician->id]));
    $this->contact = Contact::factory()->create(['first_name' => 'Ada', 'email' => 'ada@example.com', 'email_normalized' => 'ada@example.com']);
    $deal = Deal::factory()->for(Pipeline::factory()->default()->withStages())->for($this->contact)->ownedBy($this->office['agent'], $this->office['sales'])->create();

    // Monday 1 February, 08:00 in Sydney; the job is at 13:00.
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $this->booking = app(CreateBooking::class)->handle(null, $deal, new BookingSlot($this->technician->id, '2027-02-01', '13:00'));
    $this->travelTo(CarbonImmutable::parse('2027-02-01T01:31:00Z'));
    $this->leave = fn (array $data = ['minutes' => 30]) => $this->post(route('scheduling.bookings.leave', $this->booking), $data);
    $this->messages = fn () => CustomerMessage::query()->where('template_key', 'technician_on_the_way')->orderBy('id')->get();
});

test('the customer gets one email with the arrival when the technician sets off', function () {
    $this->actingAs($this->technician);
    ($this->leave)()->assertSessionHasNoErrors()->assertRedirect(route('scheduling.bookings.show', $this->booking));
    ($this->leave)(['minutes' => 60])->assertSessionHasNoErrors();

    // 12:31 and 30 minutes, rounded up to five minutes.
    $booking = $this->booking->refresh();
    expect($booking->on_the_way_at?->toIso8601String())->toBe('2027-02-01T01:31:00+00:00')
        ->and($booking->arrives_at?->toIso8601String())->toBe('2027-02-01T02:05:00+00:00');

    $message = ($this->messages)()->sole();
    expect($message->status)->toBe(MessageStatus::Sent)
        ->and($message->to_address)->toBe('ada@example.com')
        ->and($message->subject)->toStartWith('Tom from')
        ->and($message->body)->toMatch('/arrival: \**(1:05 PM|13:05)/')->not->toContain('{{')
        ->and(Activity::query()->where('type', BookingTimeline::ON_THE_WAY)->count())->toBe(1);

    $this->get(route('scheduling.bookings.show', $booking))->assertInertia(fn (Assert $page) => $page
        ->where('booking.onTheWayMessage', 'sent')
        ->has('booking.onTheWay.since')
        ->has('booking.onTheWay.arrival'));
});

test('no time is promised when the technician gives none', function () {
    $this->actingAs($this->technician);
    ($this->leave)([])->assertSessionHasNoErrors();

    expect($this->booking->refresh()->arrives_at)->toBeNull()
        ->and(($this->messages)()->sole()->body)->toContain('soon');
});

test('only who completes the job sets off for it, on its day and while it is booked', function () {
    $this->actingAs($this->office['colleague']);
    ($this->leave)()->assertForbidden();

    $this->actingAs($this->technician);
    ($this->leave)(['minutes' => 4])->assertSessionHasErrors('minutes');
    ($this->leave)(['minutes' => 241])->assertSessionHasErrors('minutes');

    $this->travelTo(CarbonImmutable::parse('2027-01-31T12:00:00Z'));
    ($this->leave)()->assertSessionHasErrors('booking');

    $this->travelTo(CarbonImmutable::parse('2027-02-01T01:31:00Z'));
    app(CancelBooking::class)->handle(null, $this->booking, null);
    ($this->leave)()->assertSessionHasErrors('booking');

    expect(($this->messages)())->toHaveCount(0);
});

test('a customer without an email address gets nothing, and the page says so', function () {
    $this->contact->update(['email' => null, 'email_normalized' => null]);
    $this->actingAs($this->technician);
    ($this->leave)()->assertSessionHasNoErrors();

    expect(($this->messages)())->toHaveCount(0);
    $this->get(route('scheduling.bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page
        ->where('booking.isReachable', false)
        ->where('booking.onTheWayMessage', null)
        ->has('booking.onTheWay'));
});

test('a job that is moved or given away starts again', function (Closure $change) {
    app(LeaveForJob::class)->handle(null, $this->booking, 30);
    $this->travel(5)->minutes();

    $change->call($this);
    expect($this->booking->refresh())->on_the_way_at->toBeNull()->arrives_at->toBeNull();

    $this->travelTo(max(now()->toImmutable(), $this->booking->starts_at->subMinutes(20)));
    app(LeaveForJob::class)->handle(null, $this->booking, 15);
    expect(($this->messages)())->toHaveCount(2);
})->with([
    'moved' => [fn () => app(RescheduleBooking::class)->handle(null, $this->booking, new BookingSlot($this->technician->id, '2027-02-03', '13:00'))],
    'given away' => [fn () => app(DispatchBooking::class)->handle(null, $this->booking, Technician::factory()->create()->user_id, null)],
]);

test('another vehicle does not take back that the technician is on the way', function () {
    app(LeaveForJob::class)->handle(null, $this->booking, 30);

    app(DispatchBooking::class)->handle(null, $this->booking, $this->technician->id, null);

    expect($this->booking->refresh()->on_the_way_at)->not->toBeNull();
});

test('no reminder follows the news that the technician is on the way', function () {
    // The reminder two hours before is due at 11:00; the technician leaves at 10:50.
    $this->travelTo(CarbonImmutable::parse('2027-01-31T23:50:00Z'));
    app(LeaveForJob::class)->handle(null, $this->booking, 45);

    $this->travelTo(CarbonImmutable::parse('2027-02-01T00:00:30Z'));
    $this->artisan('automation:sweep')->assertSuccessful();

    expect(CustomerMessage::query()->pluck('template_key')->all())->toBe(['technician_on_the_way']);
});
