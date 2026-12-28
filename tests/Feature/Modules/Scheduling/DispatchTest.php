<?php

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Events\BookingRescheduled;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use App\Modules\Scheduling\Models\Vehicle;
use App\Modules\Scheduling\Queries\BookingTimes;
use App\Modules\Scheduling\Queries\RouteOfDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'UTC']);
    // In the middle of the first job, when a move to another time is too late.
    $this->travelTo(CarbonImmutable::parse('2027-02-01T09:30:00Z'));
    $this->office = salesOffice();
    $this->other = User::factory()->create(['name' => 'Olga Other']);
    $this->van = Vehicle::factory()->create(['name' => 'Van 1', 'registration' => 'ABC123']);
    $this->truck = Vehicle::factory()->create(['name' => 'Truck', 'registration' => null]);
    $this->technician = Technician::factory()->create(['user_id' => $this->office['technician']->id, 'vehicle_id' => $this->van->id]);
    $this->otherTechnician = Technician::factory()->create(['user_id' => $this->other->id, 'position' => 1, 'vehicle_id' => $this->truck->id]);
    $deal = Deal::factory()->for(Pipeline::factory()->default()->withStages()->create())->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->book = fn (User $technician, string $start, string $end, array $with = []): Booking => Booking::factory()->forDeal($deal)->create([
        'technician_id' => $technician->id, 'starts_at' => "2027-02-01 {$start}", 'ends_at' => "2027-02-01 {$end}", 'address_line1' => '1 Main St', 'address_line2' => null, 'locality' => 'Bondi', 'postcode' => null, ...$with,
    ]);
    $this->booking = ($this->book)($this->office['technician'], '09:00', '11:00');
    $this->send = fn (User $technician, ?Vehicle $vehicle = null) => $this->actingAs($this->office['manager'])->put(route('scheduling.bookings.dispatch', $this->booking), ['technician_id' => $technician->id, 'vehicle_id' => $vehicle?->id]);
});

test('the board shows a day by technician with vehicles and a route', function () {
    storeSettings(BusinessSettings::class, ['address' => ['lines' => ['9 Depot Rd'], 'locality' => 'Sydney', 'region' => 'NSW', 'postcode' => '2000', 'country' => 'AU']]);
    ($this->book)($this->office['technician'], '13:00', '15:00', ['address_line1' => '2 High St', 'vehicle_id' => $this->truck->id]);
    ($this->book)($this->office['technician'], '15:00', '16:00', ['address_line1' => null, 'locality' => null]);
    TechnicianBlock::factory()->create(['user_id' => $this->other->id, 'starts_at' => '2027-02-01 12:00:00', 'ends_at' => '2027-02-01 14:00:00']);

    $this->actingAs($this->office['manager'])->get(route('scheduling.dispatch'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('scheduling/dispatch')
        ->where('board.date', '2027-02-01')
        ->has('board.vehicles', 2)
        ->has('board.technicians', 2)
        ->where('board.technicians.0.vehicle', 'Van 1 (ABC123)')
        ->has('board.technicians.0.jobs', 3)
        ->where('board.technicians.0.jobs.0.vehicle', 'Van 1 (ABC123)')
        ->where('board.technicians.0.jobs.0.vehicleId', null)
        ->where('board.technicians.0.jobs.0.canChange', true)
        ->where('board.technicians.0.jobs.1.vehicle', 'Truck')
        ->where('board.technicians.0.route.stops', 2)
        ->where('board.technicians.0.route.leftOut', 1)
        ->where('board.technicians.0.route.url', 'https://www.google.com/maps/dir/?api=1&origin=9%20Depot%20Rd%2C%20Sydney%20NSW%202000&destination=2%20High%20St%2C%20Bondi&waypoints=1%20Main%20St%2C%20Bondi&travelmode=driving')
        ->where('board.technicians.1.jobs', [])
        ->where('board.technicians.1.route', null)
        ->has('board.technicians.1.unavailable', 1));
});

test('only who may change jobs opens the board and sends jobs', function (string $role, int $status) {
    $this->actingAs($this->office[$role])->get(route('scheduling.dispatch'))->assertStatus($status);
    $this->put(route('scheduling.bookings.dispatch', $this->booking), ['technician_id' => $this->other->id])->assertStatus($status === 200 ? 302 : 403);
})->with([['admin', 200], ['manager', 200], ['agent', 200], ['technician', 403], ['accounts', 403]]);

test('an agent does not see on the board what a job of somebody else is', function () {
    $foreign = Booking::factory()->create(['technician_id' => $this->other->id, 'starts_at' => '2027-02-01 12:00:00', 'ends_at' => '2027-02-01 14:00:00']);

    $board = $this->actingAs($this->office['agent'])->get(route('scheduling.dispatch'))->inertiaProps('board');

    expect($board['technicians'][1]['jobs'])->toBe([])
        ->and($board['technicians'][1]['unavailable'])->toHaveCount(1)
        ->and((string) json_encode($board))->not->toContain($foreign->deal->title);
    $this->put(route('scheduling.bookings.dispatch', $foreign), ['technician_id' => $this->office['technician']->id])->assertForbidden();
});

test('a job goes to another technician at the same time, also when it has begun', function () {
    Event::fake([BookingRescheduled::class]);
    $this->booking->update(['vehicle_id' => $this->van->id]);

    ($this->send)($this->other)->assertSessionHasNoErrors()->assertRedirect(route('scheduling.dispatch', ['date' => '2027-02-01']));

    expect($this->booking->refresh()->only(['technician_id', 'vehicle_id', 'reschedule_count']))->toBe(['technician_id' => $this->other->id, 'vehicle_id' => null, 'reschedule_count' => 1])
        ->and($this->booking->starts_at->toDateTimeString())->toBe('2027-02-01 09:00:00');
    Event::assertDispatched(BookingRescheduled::class, fn (BookingRescheduled $event): bool => ! $event->timeChanged && $event->bookingId === $this->booking->id);
    $this->assertDatabaseHas('activities', ['summary' => "Job on {$this->app->make(BookingTimes::class)->of($this->booking)} given from {$this->office['technician']->name} to Olga Other"]);
});

test('only another vehicle tells nobody', function () {
    Event::fake([BookingRescheduled::class]);

    ($this->send)($this->office['technician'], $this->truck)->assertSessionHasNoErrors();

    expect($this->booking->refresh()->only(['vehicle_id', 'reschedule_count']))->toBe(['vehicle_id' => $this->truck->id, 'reschedule_count' => 0]);
    Event::assertNotDispatched(BookingRescheduled::class);
});

test('a job cannot go to somebody who is busy, away or gets no jobs', function (Closure $given) {
    $given($this);

    ($this->send)($this->other)->assertSessionHasErrors('technician_id');

    expect($this->booking->refresh()->technician_id)->toBe($this->office['technician']->id);
})->with([
    'busy' => [fn ($test) => ($test->book)($test->other, '10:00', '12:00')],
    'away' => [fn ($test) => TechnicianBlock::factory()->create(['user_id' => $test->other->id, 'starts_at' => '2027-02-01 10:30:00', 'ends_at' => '2027-02-01 14:00:00'])],
    'no new jobs' => [fn ($test) => $test->otherTechnician->update(['is_active' => false])],
]);

test('a job right after another one is no clash', function () {
    ($this->book)($this->other, '11:00', '13:00');
    ($this->book)($this->other, '07:00', '09:00');

    ($this->send)($this->other)->assertSessionHasNoErrors();
});

test('a vehicle that somebody else has at that time is refused, and a usual one is warned about', function () {
    ($this->book)($this->other, '10:00', '12:00');

    ($this->send)($this->office['technician'], $this->truck)->assertSessionHasErrors(['vehicle_id' => 'Truck is with Olga Other at that time.']);

    $this->technician->update(['vehicle_id' => $this->truck->id]);
    $board = $this->get(route('scheduling.dispatch'))->inertiaProps('board.technicians');
    expect($board[0]['jobs'][0]['vehicleAlsoWith'])->toBe('Olga Other')
        ->and($board[1]['jobs'][0]['vehicleAlsoWith'])->toBe($this->office['technician']->name);
});

test('a job that is done stays with who did it, with the vehicle it was done with', function () {
    $this->actingAs($this->office['technician'])->post(route('scheduling.bookings.complete', $this->booking))->assertSessionHasNoErrors();
    $this->technician->update(['vehicle_id' => $this->truck->id]);

    ($this->send)($this->other)->assertSessionHasErrors('booking');

    expect($this->booking->refresh()->vehicle_id)->toBe($this->van->id);
});

test('an admin adds and changes vehicles', function () {
    $this->actingAs($this->office['admin'])->post(route('scheduling.vehicles.store'), ['name' => 'Van 2', 'registration' => '', 'is_active' => true])->assertRedirect(route('scheduling.vehicles.index'));
    $this->post(route('scheduling.vehicles.store'), ['name' => 'Van 2', 'is_active' => true])->assertSessionHasErrors('name');

    $this->get(route('scheduling.vehicles.index'))->assertInertia(fn (Assert $page) => $page
        ->component('scheduling/admin/vehicles')
        ->has('vehicles', 3)
        ->where('vehicles.1.technicians', [$this->office['technician']->name])
        ->where('vehicles.2.registration', null));
    $this->actingAs($this->office['agent'])->get(route('scheduling.vehicles.index'))->assertForbidden();
});

test('a vehicle taken out of use leaves its technicians and the jobs to come', function () {
    $done = ($this->book)($this->office['technician'], '06:00', '07:00', ['status' => 'completed', 'completed_at' => now(), 'vehicle_id' => $this->van->id]);
    $this->booking->update(['vehicle_id' => $this->van->id]);

    $this->actingAs($this->office['admin'])->put(route('scheduling.vehicles.update', $this->van), ['name' => 'Van 1', 'registration' => 'ABC123', 'is_active' => false])->assertSessionHasNoErrors();

    expect($this->technician->refresh()->vehicle_id)->toBeNull()
        ->and($this->booking->refresh()->vehicle_id)->toBeNull()
        ->and($done->refresh()->vehicle_id)->toBe($this->van->id);
    ($this->send)($this->office['technician'], $this->van)->assertSessionHasErrors('vehicle_id');
});

test('the usual vehicle of a technician stays when a form says nothing about it', function () {
    $update = fn (array $fields) => $this->actingAs($this->office['admin'])->put(route('scheduling.technicians.update', $this->technician), ['colour' => '#112233', 'is_active' => true, ...$fields])->assertSessionHasNoErrors();

    $update([]);
    expect($this->technician->refresh()->vehicle_id)->toBe($this->van->id);

    $update(['vehicle_id' => null]);
    expect($this->technician->refresh()->vehicle_id)->toBeNull();
});

test('my jobs link a route through the jobs of today from where the technician is', function () {
    ($this->book)($this->office['technician'], '13:00', '15:00', ['address_line1' => '2 High St']);

    $this->actingAs($this->office['technician'])->get(route('scheduling.my-jobs'))->assertInertia(fn (Assert $page) => $page
        ->where('route.url', 'https://www.google.com/maps/dir/?api=1&destination=2%20High%20St%2C%20Bondi&waypoints=1%20Main%20St%2C%20Bondi&travelmode=driving'));
});

test('a route stays within what Google takes', function (string $street, int $stops) {
    $bookings = array_map(fn (int $number): Booking => new Booking(['status' => 'scheduled', 'address_line1' => "{$number} {$street}"]), range(1, 12));

    $route = app(RouteOfDay::class)->of($bookings);

    expect($route['stops'])->toBeLessThanOrEqual($stops)->toBeGreaterThan(1)
        ->and($route['stops'] + $route['leftOut'])->toBe(12)
        ->and(strlen($route['url']))->toBeLessThanOrEqual(2048);
})->with([['Main St', 10], [str_repeat('é', 60), 9]]);

test('Claude reads the board and sends a job', function () {
    $manager = $this->office['manager'];
    grantPermissions($manager->roles->sole(), ['assistant.connection.use']);

    toolData(callTool($manager, 'read-admin', ['action' => 'scheduling.dispatch', 'parameters' => ['date' => '2027-02-01']]));
    toolData(callTool($manager, 'change-admin', ['action' => 'scheduling.bookings.dispatch', 'parameters' => ['booking' => $this->booking->id], 'fields' => ['technician_id' => $this->other->id]]));

    expect($this->booking->refresh()->technician_id)->toBe($this->other->id);
});
