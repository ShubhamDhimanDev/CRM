<?php

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Actions\CreateBooking;
use App\Modules\Scheduling\Data\BookingSlot;
use App\Modules\Scheduling\Data\Settings\BookingWindowsSettings;
use App\Modules\Scheduling\Data\Settings\BusinessHoursSettings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use App\Modules\Scheduling\Queries\FreeWindows;
use App\Modules\Scheduling\Queries\WindowGrid;
use Carbon\CarbonImmutable;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'currency' => 'AUD']);
    // 08:00 on Monday 1 February in Sydney, still Sunday in UTC.
    $this->travelTo(CarbonImmutable::parse('2027-01-31T21:00:00Z'));
    $this->technician = User::factory()->create();
    $this->profile = Technician::factory()->create(['user_id' => $this->technician->id]);
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    $this->deal = Deal::factory()->for($this->pipeline)->create();
    $this->actingAs(adminUser());
    $this->slot = fn (string $date = '2027-02-02', string $window = '09:00', int $windows = 1, ?int $technician = null): array => [
        'technician_id' => $technician ?? $this->technician->id, 'date' => $date, 'window' => $window, 'windows' => $windows,
    ];
    $this->book = fn (...$slot) => $this->post(route('scheduling.bookings.store', $this->deal), ($this->slot)(...$slot));
    $this->free = fn (string $date): array => array_map(fn ($free): string => $free->window->start, app(FreeWindows::class)->handle($date, $date));
});

test('a job is stored at the hour of the install', function (string $date, string $utc) {
    ($this->book)($date, '09:00', 2)->assertSessionHasNoErrors();

    $booking = Booking::query()->sole();
    expect($booking->starts_at->toIso8601String())->toBe($utc)
        ->and($booking->starts_at->diffInHours($booking->ends_at))->toBe(4.0)
        ->and($booking->local_date)->toBe($date)
        ->and($booking->contact_id)->toBe($this->deal->contact_id);
})->with([
    'summer time' => ['2027-02-02', '2027-02-01T22:00:00+00:00'],
    'the Monday after the clock went back' => ['2027-04-05', '2027-04-04T23:00:00+00:00'],
    'the Monday after the clock went forward' => ['2027-10-04', '2027-10-03T22:00:00+00:00'],
]);

test('windows on the day of a clock change begin at real times and never overlap', function (string $date, array $starts) {
    storeSettings(BusinessHoursSettings::class, ['days' => [['weekday' => 7, 'is_open' => true, 'open' => '00:00', 'close' => '06:00']]]);
    storeSettings(BookingWindowsSettings::class, ['length_minutes' => 60]);

    $windows = app(WindowGrid::class)->on($date);

    expect(array_map(fn ($window): string => $window->start, $windows))->toBe($starts);
    foreach (array_slice($windows, 1) as $index => $window) {
        expect($window->startsAt->greaterThanOrEqualTo($windows[$index]->endsAt))->toBeTrue();
    }
})->with([
    'the clock skips 02:00' => ['2027-10-03', ['00:00', '01:00', '03:00', '04:00', '05:00']],
    'the clock repeats 02:00' => ['2027-04-04', ['00:00', '01:00', '02:00', '03:00', '04:00', '05:00']],
]);

test('there are no windows on a closed day', function () {
    storeSettings(BookingWindowsSettings::class, ['closed_dates' => ['2027-02-03']]);

    expect(($this->free)('2027-02-02'))->toBe(['09:00', '11:00', '13:00', '15:00'])
        ->and(($this->free)('2027-02-03'))->toBe([])
        ->and(($this->free)('2027-02-06'))->toBe([]);
    ($this->book)('2027-02-03')->assertSessionHasErrors('window');
});

test('a window that is too soon is neither shown nor booked', function () {
    expect(($this->free)('2027-02-01'))->toBe(['09:00', '11:00', '13:00', '15:00']);

    $this->travel(1)->seconds();

    expect(($this->free)('2027-02-01'))->toBe(['11:00', '13:00', '15:00']);
    ($this->book)('2027-02-01')->assertSessionHasErrors('window');
    ($this->book)('2027-01-29')->assertSessionHasErrors('window');
});

test('a taken window cannot be booked twice, the ones beside it can', function () {
    ($this->book)(window: '11:00')->assertSessionHasNoErrors();

    expect(($this->free)('2027-02-02'))->toBe(['09:00', '13:00', '15:00']);
    ($this->book)(window: '11:00')->assertSessionHasErrors('window');
    ($this->book)(window: '09:00', windows: 2)->assertSessionHasErrors('window');
    ($this->book)(window: '09:00')->assertSessionHasNoErrors();
    ($this->book)(window: '13:00')->assertSessionHasNoErrors();
});

test('a technician takes as many jobs in a window as set', function () {
    storeSettings(BookingWindowsSettings::class, ['capacity_per_technician' => 2]);

    ($this->book)()->assertSessionHasNoErrors();
    ($this->book)()->assertSessionHasNoErrors();
    ($this->book)()->assertSessionHasErrors('window');
});

test('a cancelled job gives its window back', function () {
    ($this->book)()->assertSessionHasNoErrors();
    $this->post(route('scheduling.bookings.cancel', Booking::query()->sole()), ['reason' => 'Rain'])->assertSessionHasNoErrors();

    ($this->book)()->assertSessionHasNoErrors();
});

test('a job must fit the business hours and the longest job', function () {
    ($this->book)(window: '15:00', windows: 2)->assertSessionHasErrors('windows');
    ($this->book)(windows: 5)->assertSessionHasErrors('windows');
    ($this->book)(window: '10:00')->assertSessionHasErrors('window');
    expect(Booking::query()->count())->toBe(0);
});

test('someone who cannot be booked is refused', function (Closure $technician) {
    ($this->book)(technician: $technician->call($this))->assertSessionHasErrors('technician_id');
})->with([
    'no technician' => [fn (): int => User::factory()->create()->id],
    'a paused one' => [fn (): int => Technician::factory()->inactive()->create()->user_id],
    'a deactivated user' => [fn (): int => Technician::factory()->create(['user_id' => User::factory()->create(['deactivated_at' => now()])->id])->user_id],
]);

test('a job is booked on an open deal only, and moves it on', function () {
    $stage = PipelineStage::factory()->for($this->pipeline)->create(['position' => 1, 'purpose' => CreateBooking::STAGE_PURPOSE]);
    ($this->book)()->assertSessionHasNoErrors();
    expect($this->deal->refresh()->stage_id)->toBe($stage->id);

    $this->deal = Deal::factory()->for($this->pipeline)->won()->create();
    ($this->book)(window: '11:00')->assertSessionHasErrors('deal');
});

test('a technician who is away cannot be booked in that time', function () {
    $this->post(route('scheduling.technicians.blocks.store', $this->profile), [
        'all_day' => false, 'starts_on' => '2027-02-02', 'starts_time' => '10:00', 'ends_on' => '2027-02-02', 'ends_time' => '13:00',
    ])->assertSessionHasNoErrors();

    expect(($this->free)('2027-02-02'))->toBe(['13:00', '15:00']);
    ($this->book)()->assertSessionHasErrors('window');
    ($this->book)(window: '13:00')->assertSessionHasNoErrors();
});

test('leave of 31 whole days is accepted, also when the clock changes in it', function (string $from, string $to, string $dayAfter, bool $isAccepted) {
    $response = $this->post(route('scheduling.technicians.blocks.store', $this->profile), ['all_day' => true, 'starts_on' => $from, 'ends_on' => $to]);

    $isAccepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('ends');
    expect(TechnicianBlock::query()->count())->toBe($isAccepted ? 1 : 0);

    if ($isAccepted) {
        expect(($this->free)($to))->toBe([])->and(($this->free)($dayAfter))->not->toBe([]);
    }
})->with([
    'no change' => ['2027-05-01', '2027-05-31', '2027-06-01', true],
    'the clock goes back' => ['2027-03-23', '2027-04-22', '2027-04-23', true],
    'the clock goes forward' => ['2027-09-29', '2027-10-29', '2027-11-01', true],
    'one day more' => ['2027-05-01', '2027-06-01', '2027-06-02', false],
    'one day more when the clock goes forward' => ['2027-09-29', '2027-10-30', '2027-11-01', false],
]);

test('leave must end after it starts', function () {
    $this->post(route('scheduling.technicians.blocks.store', $this->profile), ['all_day' => false, 'starts_on' => '2027-02-02', 'starts_time' => '10:00', 'ends_on' => '2027-02-02', 'ends_time' => '10:00'])->assertSessionHasErrors('ends');
});

test('a moved job frees its old window and keeps count of its moves', function () {
    ($this->book)()->assertSessionHasNoErrors();
    $booking = Booking::query()->sole();

    $this->put(route('scheduling.bookings.time.update', $booking), ($this->slot)(windows: 2))->assertSessionHasNoErrors();
    $this->put(route('scheduling.bookings.time.update', $booking), ($this->slot)('2027-02-04', '13:00'))->assertSessionHasNoErrors();

    expect($booking->refresh()->local_date)->toBe('2027-02-04')
        ->and($booking->starts_at->toIso8601String())->toBe('2027-02-04T02:00:00+00:00')
        ->and($booking->reschedule_count)->toBe(2)
        ->and(($this->free)('2027-02-02'))->toHaveCount(4);
    $this->put(route('scheduling.bookings.time.update', $booking), ($this->slot)('2027-02-04', '13:00'))->assertSessionHasNoErrors();
    expect($booking->refresh()->reschedule_count)->toBe(2);
});

test('a job is completed from its own day on, by the day of the install', function () {
    ($this->book)()->assertSessionHasNoErrors();
    $booking = Booking::query()->sole();

    $this->travelTo(CarbonImmutable::parse('2027-02-01T12:59:59Z'));
    $this->post(route('scheduling.bookings.complete', $booking))->assertSessionHasErrors('booking');

    $this->travelTo(CarbonImmutable::parse('2027-02-01T13:00:00Z'));
    $this->post(route('scheduling.bookings.complete', $booking))->assertSessionHasNoErrors();
    expect($booking->refresh()->status)->toBe(BookingStatus::Completed);
    $this->post(route('scheduling.bookings.cancel', $booking))->assertSessionHasErrors('booking');
    $this->put(route('scheduling.bookings.time.update', $booking), ($this->slot)('2027-02-04'))->assertSessionHasErrors('booking');
});

test('losing or deleting a deal cancels its jobs to come and leaves finished ones', function (string $how) {
    ($this->book)()->assertSessionHasNoErrors();
    $booking = Booking::query()->sole();
    $done = Booking::factory()->forDeal($this->deal)->completed()->create();

    $how === 'lost'
        ? $this->post(route('deals.lost', $this->deal), ['lost_reason_id' => LostReason::factory()->create()->id])->assertSessionHasNoErrors()
        : $this->delete(route('deals.destroy', $this->deal))->assertSessionHasNoErrors();

    expect($booking->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($done->refresh()->status)->toBe(BookingStatus::Completed)
        ->and(($this->free)('2027-02-02'))->toContain('09:00');
})->with(['lost', 'deleted']);

test('winning a deal keeps its jobs', function () {
    ($this->book)()->assertSessionHasNoErrors();
    $this->post(route('deals.won', $this->deal), ['value' => '10'])->assertSessionHasNoErrors();

    expect($this->deal->refresh()->status)->toBe(DealStatus::Won)
        ->and(Booking::query()->sole()->status)->toBe(BookingStatus::Scheduled);
});

test('a slot that was taken since the page was opened is refused under the lock', function () {
    app(CreateBooking::class)->handle(null, Deal::factory()->for($this->pipeline)->create(), new BookingSlot($this->technician->id, '2027-02-02', '09:00'));

    ($this->book)()->assertSessionHasErrors('window');
    expect(Booking::query()->count())->toBe(1);
});
