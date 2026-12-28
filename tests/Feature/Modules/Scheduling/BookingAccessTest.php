<?php

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'UTC']);
    // A Monday.
    $this->travelTo(CarbonImmutable::parse('2027-02-01T08:00:00Z'));
    $this->office = salesOffice();
    $this->other = User::factory()->create();
    $this->pipeline = Pipeline::factory()->default()->withStages()->create();
    Technician::factory()->create(['user_id' => $this->office['technician']->id]);
    Technician::factory()->create(['user_id' => $this->other->id, 'position' => 1]);
    $booking = fn (string $owner, string $team, User $technician, int $hour): Booking => Booking::factory()
        ->forDeal(Deal::factory()->for($this->pipeline)->ownedBy($this->office[$owner], $this->office[$team])->create())
        ->create(['technician_id' => $technician->id, 'starts_at' => CarbonImmutable::parse("2027-02-01 {$hour}:00:00"), 'notes' => "secret of {$owner}"]);

    $this->bookings = [
        'agent' => $booking('agent', 'sales', $this->office['technician'], 9),
        'colleague' => $booking('colleague', 'sales', $this->other, 11),
        'outsider' => $booking('outsider', 'service', $this->other, 13),
    ];
});

dataset('who sees which bookings', [
    'an admin sees all' => ['admin', ['agent', 'colleague', 'outsider']],
    'a manager sees the team' => ['manager', ['agent', 'colleague']],
    'an agent sees the jobs of their deals' => ['agent', ['agent']],
    'accounts sees all' => ['accounts', ['agent', 'colleague', 'outsider']],
    'a field technician sees the jobs they do' => ['technician', ['agent']],
]);

test('the calendar and the pages of jobs show a role only its jobs', function (string $viewer, array $visible) {
    $expected = collect($visible)->map(fn (string $key): int => $this->bookings[$key]->id)->all();

    $response = $this->actingAs($this->office[$viewer])->get(route('scheduling.calendar', ['view' => 'day', 'date' => '2027-02-01']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('calendar.bookings', fn ($bookings): bool => collect($bookings)->pluck('id')->all() === $expected));

    foreach ($this->bookings as $key => $booking) {
        $isVisible = in_array($key, $visible, true);
        $this->get(route('scheduling.bookings.show', $booking))->assertStatus($isVisible ? 200 : 403);
        expect(str_contains((string) json_encode($response->inertiaProps('calendar')), $booking->deal->title))->toBe($isVisible);
    }
})->with('who sees which bookings');

test('who books jobs sees that a technician is busy, but not with what', function () {
    $calendar = $this->actingAs($this->office['agent'])->get(route('scheduling.calendar', ['view' => 'day']))->inertiaProps('calendar');

    expect($calendar['busy'])->toHaveCount(2)
        ->and(array_keys($calendar['busy'][0]))->toBe(['technicianId', 'date', 'startsAt', 'window']);
    expect($this->actingAs($this->office['technician'])->get(route('scheduling.calendar', ['view' => 'day']))->inertiaProps('calendar.busy'))->toBe([]);
});

test('why a technician is away is told only to those who enter it', function () {
    TechnicianBlock::factory()->between('2027-02-01 15:00:00', '2027-02-01 17:00:00')->create(['user_id' => $this->other->id, 'reason' => 'Surgery']);
    $reason = fn (string $user): ?string => $this->actingAs($this->office[$user])->get(route('scheduling.calendar', ['view' => 'day']))->inertiaProps('calendar.blocks')[0]['reason'];

    expect($reason('manager'))->toBe('Surgery')->and($reason('agent'))->toBeNull();
});

test('nobody changes a job outside their access', function (string $user, string $booking) {
    $booking = $this->bookings[$booking];
    $this->actingAs($this->office[$user]);

    $this->put(route('scheduling.bookings.update', $booking), ['notes' => 'Changed'])->assertForbidden();
    $this->get(route('scheduling.bookings.time.edit', $booking))->assertForbidden();
    $this->put(route('scheduling.bookings.time.update', $booking), ['technician_id' => $this->other->id, 'date' => '2027-02-02', 'window' => '09:00', 'windows' => 1])->assertForbidden();
    $this->post(route('scheduling.bookings.cancel', $booking))->assertForbidden();
    $this->post(route('scheduling.bookings.complete', $booking))->assertForbidden();

    expect($booking->refresh()->status)->toBe(BookingStatus::Scheduled)->and($booking->notes)->toStartWith('secret');
})->with([
    'an agent and a colleague' => ['agent', 'colleague'],
    'a manager and another team' => ['manager', 'outsider'],
    'a technician and another one\'s job' => ['technician', 'colleague'],
    'accounts, who only read' => ['accounts', 'agent'],
]);

test('a technician completes their job but does not move or cancel it', function () {
    $booking = $this->bookings['agent'];
    $this->actingAs($this->office['technician']);

    $this->post(route('scheduling.bookings.cancel', $booking))->assertForbidden();
    $this->post(route('scheduling.bookings.complete', $booking), ['note' => 'All good'])->assertSessionHasNoErrors()->assertRedirect(route('scheduling.bookings.show', $booking));

    expect($booking->refresh()->status)->toBe(BookingStatus::Completed)
        ->and($booking->completed_by)->toBe($this->office['technician']->id)
        ->and($booking->completion_note)->toBe('All good');
});

test('a technician finds their jobs of the week and those they are late with', function () {
    $late = Booking::factory()->create(['technician_id' => $this->office['technician']->id, 'starts_at' => '2027-01-29 10:00:00']);
    Booking::factory()->create(['technician_id' => $this->office['technician']->id, 'starts_at' => '2027-02-09 10:00:00']);

    $this->actingAs($this->office['technician'])->get(route('scheduling.my-jobs'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('jobs', fn ($jobs): bool => collect($jobs)->pluck('id')->all() === [$this->bookings['agent']->id])
            ->where('late', fn ($jobs): bool => collect($jobs)->pluck('id')->all() === [$late->id]));
});

test('a job is booked only on a deal the user sees, by roles that book', function (string $user, string $deal, bool $mayBook) {
    $deal = $this->bookings[$deal]->deal;
    $slot = ['technician_id' => $this->other->id, 'date' => '2027-02-02', 'window' => '09:00', 'windows' => 1];

    $response = $this->actingAs($this->office[$user])->post(route('scheduling.bookings.store', $deal), $slot);

    $mayBook ? $response->assertSessionHasNoErrors()->assertRedirect() : $response->assertForbidden();
    expect(Booking::query()->where('deal_id', $deal->id)->count())->toBe($mayBook ? 2 : 1);
})->with([
    ['admin', 'outsider', true], ['manager', 'colleague', true], ['manager', 'outsider', false], ['agent', 'agent', true],
    ['agent', 'colleague', false], ['accounts', 'agent', false], ['technician', 'agent', false],
]);

test('only an admin or manager manages technicians', function (string $user, int $status) {
    $technician = Technician::query()->firstOrFail();
    $this->actingAs($this->office[$user]);

    $this->get(route('scheduling.technicians.index'))->assertStatus($status);
    $this->post(route('scheduling.technicians.blocks.store', $technician), ['all_day' => true, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-01'])->assertStatus($status === 200 ? 302 : 403);
    expect(TechnicianBlock::query()->count())->toBe($status === 200 ? 1 : 0);
})->with([['admin', 200], ['manager', 200], ['agent', 403], ['accounts', 403], ['technician', 403]]);

test('a new owner of the deal takes over its job to come, and the old one no longer sees it', function () {
    $booking = $this->bookings['agent'];
    $done = Booking::factory()->forDeal($booking->deal)->completed()->create(['technician_id' => $this->other->id]);

    $this->actingAs($this->office['manager'])->put(route('deals.owner', $booking->deal), ['owner_id' => $this->office['colleague']->id])->assertSessionHasNoErrors();

    expect($booking->refresh()->owner_id)->toBe($this->office['colleague']->id)
        ->and($done->refresh()->owner_id)->toBe($this->office['agent']->id);
    $this->actingAs($this->office['agent'])->get(route('scheduling.bookings.show', $booking))->assertForbidden();
    $this->actingAs($this->office['colleague'])->get(route('scheduling.bookings.show', $booking))->assertOk();
});

test('a technician sees no contact or deal beyond their job', function () {
    $booking = $this->bookings['agent'];

    $this->actingAs($this->office['technician'])->get(route('scheduling.bookings.show', $booking))
        ->assertInertia(fn (Assert $page) => $page->where('booking.deal.canView', false)->where('booking.contact.canView', false)->where('can.update', false)->where('can.complete', true));
    $this->get(route('contacts.show', Contact::query()->findOrFail($booking->contact_id)))->assertForbidden();
});
