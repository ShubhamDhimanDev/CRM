<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Scheduling\Actions\LocateAddresses;
use App\Modules\Scheduling\Models\AddressLocation;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
| The dispatch board on a map (DES-0041), with simulated answers of Google
| made up from its documentation.
*/

/** @return array<string, mixed> */
function googlePlace(float $latitude, float $longitude, string $type = 'ROOFTOP', bool $isPartial = false): array
{
    return ['status' => 'OK', 'results' => [['geometry' => ['location' => ['lat' => $latitude, 'lng' => $longitude], 'location_type' => $type], ...($isPartial ? ['partial_match' => true] : [])]]];
}

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'UTC']);
    storeSettings(BusinessSettings::class, ['address' => ['lines' => ['9 Depot Rd'], 'locality' => 'Sydney', 'region' => 'NSW', 'postcode' => '2000', 'country' => 'AU']]);
    $this->travelTo(CarbonImmutable::parse('2027-02-01T09:30:00Z'));
    Http::preventStrayRequests();
    $this->office = salesOffice();
    Technician::factory()->create(['user_id' => $this->office['technician']->id]);
    $this->job = fn (?string $street, array $with = []): Booking => Booking::factory()->create([
        'technician_id' => $this->office['technician']->id, 'starts_at' => '2027-02-01 10:00', 'ends_at' => '2027-02-01 11:00',
        'address_line1' => $street, 'address_line2' => null, 'locality' => null, 'postcode' => null, ...$with,
    ]);
    $this->connect = fn (): IntegrationConnection => IntegrationConnection::factory()->forProvider('google_maps')
        ->withCredentials(['server_key' => 'server-1'])
        ->create(['settings' => ['browser_key' => 'browser-1', 'map_id' => 'map-1']]);
    /** The page comes first and then asks for its places. */
    $this->places = function (?User $user = null): array {
        $found = new ArrayObject;
        $this->actingAs($user ?? $this->office['admin'])->get(route('scheduling.dispatch.map'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->missing('map')
            ->loadDeferredProps(fn (Assert $reload) => $found->exchangeArray($reload->toArray()['props']['map'])));

        return $found->getArrayCopy();
    };
});

test('without a connected account there is no map, and only who manages connections is pointed to it', function () {
    $this->actingAs($this->office['admin'])->get(route('scheduling.dispatch.map', ['date' => '2027-02-03']))->assertRedirect(route('scheduling.dispatch', ['date' => '2027-02-03']));

    expect($this->get(route('scheduling.dispatch'))->inertiaProps())->hasMap->toBeFalse()->connectMapUrl->toBe('/admin/integrations/connections')
        ->and($this->actingAs($this->office['manager'])->get(route('scheduling.dispatch'))->inertiaProps('connectMapUrl'))->toBeNull();
});

test('the map shows where the jobs and the business are and asks Google once for an address', function () {
    ($this->connect)();
    $exact = ($this->job)('1 Main St');
    $rough = ($this->job)('2 Long Rd');
    $unknown = ($this->job)('Behind the pub');
    ($this->job)(null);
    Http::fake(fn (Request $request) => Http::response(match ($request['address']) {
        '1 Main St' => googlePlace(-33.89, 151.27),
        '2 Long Rd' => googlePlace(-33.8, 151.1, isPartial: true),
        '9 Depot Rd, Sydney NSW 2000' => googlePlace(-33.86, 151.2),
        'Behind the pub' => ['status' => 'ZERO_RESULTS', 'results' => []],
    }));

    $map = ($this->places)();

    expect($map)->toMatchArray(['date' => '2027-02-01', 'business' => ['latitude' => -33.86, 'longitude' => 151.2, 'isExact' => true], 'pending' => 0, 'failed' => false])
        ->and($map['places'])->toEqualCanonicalizing([
            ['jobId' => $exact->id, 'place' => ['latitude' => -33.89, 'longitude' => 151.27, 'isExact' => true]],
            ['jobId' => $rough->id, 'place' => ['latitude' => -33.8, 'longitude' => 151.1, 'isExact' => false]],
            ['jobId' => $unknown->id, 'place' => null],
        ]);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://maps.googleapis.com/maps/api/geocode/json?') && $request['region'] === 'au' && $request['key'] === 'server-1');

    ($this->places)();
    Http::assertSentCount(4);
});

test('an address is asked for again after 29 days, and its position is deleted by then', function () {
    ($this->connect)();
    ($this->job)('1 Main St', ['starts_at' => '2027-02-01 10:00']);
    Http::fake(['maps.googleapis.com/*' => Http::response(googlePlace(-33.89, 151.27))]);
    ($this->places)();

    $this->travelTo(CarbonImmutable::parse('2027-03-01T09:00:00Z'));
    $this->artisan('model:prune', ['--model' => [AddressLocation::class]]);
    expect(AddressLocation::query()->count())->toBe(2);

    $this->travelTo(CarbonImmutable::parse('2027-03-02T09:30:00Z'));
    expect(AddressLocation::usable()->count())->toBe(0);
    $this->artisan('model:prune', ['--model' => [AddressLocation::class]]);
    expect(AddressLocation::query()->count())->toBe(0);
});

test('many addresses are looked up in steps', function () {
    ($this->connect)();
    foreach (range(1, LocateAddresses::LOOKUPS_MAX + 2) as $number) {
        ($this->job)("{$number} Main St");
    }
    Http::fake(['maps.googleapis.com/*' => Http::response(googlePlace(-33.89, 151.27))]);

    expect(($this->places)())->pending->toBe(3)->places->toHaveCount(LocateAddresses::LOOKUPS_MAX - 1)
        ->and(($this->places)())->pending->toBe(0)->places->toHaveCount(LocateAddresses::LOOKUPS_MAX + 2);
});

test('trouble at Google stops the lookups and stores nothing', function (array $answer, int $status, ConnectionStatus $connectionStatus) {
    $connection = ($this->connect)();
    ($this->job)('1 Main St');
    ($this->job)('2 Main St');
    Http::fake(['maps.googleapis.com/*' => Http::response($answer, $status)]);

    expect(($this->places)())->failed->toBeTrue()->pending->toBe(3)->places->toBe([])
        ->and(AddressLocation::query()->count())->toBe(0)
        ->and($connection->refresh()->status)->toBe($connectionStatus)
        ->and((string) $connection->last_error)->not->toContain('server-1');
})->with([
    'the limit is reached' => [['status' => 'OVER_QUERY_LIMIT', 'results' => []], 200, ConnectionStatus::Active],
    'the key is refused' => [['status' => 'REQUEST_DENIED', 'results' => [], 'error_message' => 'The key server-1 is invalid.'], 200, ConnectionStatus::Error],
    'a request Google rejects' => [[], 403, ConnectionStatus::Active],
]);

test('only who dispatches opens the map, and only the jobs they see are looked up', function () {
    ($this->connect)();
    ($this->job)('1 Main St');
    Http::fake(['maps.googleapis.com/*' => Http::response(googlePlace(-33.86, 151.2))]);

    expect(($this->places)($this->office['agent'])['places'])->toBe([]);
    Http::assertNotSent(fn (Request $request): bool => $request['address'] === '1 Main St');
    $this->actingAs($this->office['technician'])->get(route('scheduling.dispatch.map'))->assertForbidden();
});

test('only the page of the map may load from Google, so it is always loaded in full', function () {
    ($this->connect)();
    $this->actingAs($this->office['admin']);

    $page = $this->get(route('scheduling.dispatch.map'))->assertOk();
    expect((string) $page->headers->get('Content-Security-Policy'))->toContain("script-src 'self' 'nonce-")->toContain('https://maps.googleapis.com')
        ->and($page->getContent())->toContain('browser-1')->not->toContain('server-1')
        ->and((string) $this->get(route('scheduling.dispatch'))->headers->get('Content-Security-Policy'))->toContain("script-src 'self' 'nonce-")->not->toContain('google');

    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
        ->get(route('scheduling.dispatch.map'))->assertStatus(409)->assertHeader('X-Inertia-Location', route('scheduling.dispatch.map'));
});

test('a job changed on the map leads back to the map', function () {
    ($this->connect)();
    $booking = ($this->job)('1 Main St');

    $this->actingAs($this->office['admin'])->put(route('scheduling.bookings.dispatch', $booking), ['technician_id' => $this->office['technician']->id, 'on_map' => true])
        ->assertRedirect(route('scheduling.dispatch.map', ['date' => '2027-02-01']));
});

test('the check of the connection finds a refused key and one key used twice', function (array $credentials, string $answer, ConnectionStatus $status) {
    $connection = ($this->connect)();
    $connection->forceFill(['credentials' => $credentials])->save();
    Http::fake(['maps.googleapis.com/*' => Http::response(['status' => $answer, 'results' => []])]);

    app(CheckConnection::class)->handle($connection->refresh());

    expect($connection->refresh()->status)->toBe($status);
})->with([
    'accepted' => [['server_key' => 'server-1'], 'OK', ConnectionStatus::Active],
    'refused' => [['server_key' => 'server-1'], 'REQUEST_DENIED', ConnectionStatus::Error],
    'no billing account' => [['server_key' => 'server-1'], 'OVER_DAILY_LIMIT', ConnectionStatus::Error],
    'the public key' => [['server_key' => 'browser-1'], 'OK', ConnectionStatus::Error],
]);
