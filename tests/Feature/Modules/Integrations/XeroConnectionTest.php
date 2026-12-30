<?php

use App\Modules\Accounting\Contracts\AccountingUnavailable;
use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\Adapters\Xero\XeroAccounting;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Accounting\Fixtures\FakeXero;

/*
| Signing in at Xero with the client's own app and keeping that sign-in
| alive (DES-0035). Xero's answers are made up from its documentation.
*/

const ORGANISATIONS = [
    ['id' => 'connection-1', 'tenantId' => 'org-1', 'tenantType' => 'ORGANISATION', 'tenantName' => 'Demo Company (AU)'],
    ['id' => 'connection-2', 'tenantId' => 'practice-1', 'tenantType' => 'PRACTICE', 'tenantName' => 'A practice'],
];

/** @return array<string, mixed> */
function xeroTokens(string $name, string $scope = 'offline_access accounting.invoices accounting.payments accounting.contacts accounting.settings.read'): array
{
    return ['access_token' => "token-{$name}", 'refresh_token' => "refresh-{$name}", 'expires_in' => 1800, 'token_type' => 'Bearer', 'scope' => $scope];
}

/** The state Xero gets with the sign-in. */
function signInAtXero(): string
{
    $address = test()->get(route('integrations.oauth.redirect', 'xero'))->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url((string) $address, PHP_URL_QUERY), $query);

    expect($address)->toStartWith('https://login.xero.com/identity/connect/authorize?')
        ->and($query['client_id'])->toBe('client-1')->and($query['response_type'])->toBe('code')
        ->and($query['redirect_uri'])->toBe(route('integrations.oauth.callback', 'xero'))
        ->and($query['scope'])->toBe('offline_access accounting.invoices accounting.payments accounting.contacts accounting.settings.read');

    return $query['state'];
}

it('connects the organisation the administrator chooses', function () {
    FakeXero::app();
    Http::preventStrayRequests();
    Http::fake(['https://identity.xero.com/connect/token' => Http::response(xeroTokens('1')), 'https://api.xero.com/connections' => Http::response(ORGANISATIONS), 'https://api.xero.com/*' => Http::response(['Organisations' => []])]);
    $this->actingAs(adminUser());

    $this->get(route('integrations.oauth.callback', ['provider' => 'xero', 'code' => 'code-1', 'state' => signInAtXero()]))->assertRedirect(route('integrations.accounts.index', 'xero'));
    $this->get(route('integrations.accounts.index', 'xero'))->assertInertia(fn (Assert $page) => $page
        ->where('provider.accountNoun', 'organisation')
        ->where('accounts', [['id' => 'org-1', 'name' => 'Demo Company (AU)']]));
    $this->post(route('integrations.accounts.store', 'xero'), ['account' => 'org-1'])->assertSessionHasNoErrors()->assertRedirect();

    $connection = IntegrationConnection::query()->sole();
    expect($connection)->external_account_id->toBe('org-1')->label->toBe('Demo Company (AU)')->token_expires_at->not->toBeNull()
        ->and($connection->secrets()->get('refresh_token'))->toBe('refresh-1');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://identity.xero.com/connect/token'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('client-1:secret-1'))
        && $request->data() === ['grant_type' => 'authorization_code', 'code' => 'code-1', 'redirect_uri' => route('integrations.oauth.callback', 'xero')]);
});

it('connects nothing without every permission', function () {
    FakeXero::app();
    Http::fake(['https://identity.xero.com/*' => Http::response(xeroTokens('1', 'offline_access accounting.invoices'))]);
    $this->actingAs(adminUser());

    $this->get(route('integrations.oauth.callback', ['provider' => 'xero', 'code' => 'code-1', 'state' => signInAtXero()]))
        ->assertRedirect(route('integrations.apps.edit', 'xero'));
    expect(IntegrationConnection::query()->count())->toBe(0);
});

it('renews the sign-in and stores the new one', function () {
    $connection = FakeXero::connect();
    $connection->update(['token_expires_at' => now()->addMinute()]);
    Http::fake(['https://identity.xero.com/*' => Http::response(xeroTokens('2')), 'https://api.xero.com/*' => Http::response(['Accounts' => [], 'TaxRates' => []])]);

    app(XeroAccounting::class)->choices();

    expect($connection->refresh()->secrets()->get('refresh_token'))->toBe('refresh-2')->and($connection->token_expires_at?->isAfter(now()->addMinutes(29)))->toBeTrue();
    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->data() === ['grant_type' => 'refresh_token', 'refresh_token' => 'refresh-1']);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer token-2') && $request->hasHeader('xero-tenant-id', 'org-1'));
});

it('renews a token Xero refuses before its time', function () {
    $connection = FakeXero::connect();
    Http::fake([
        'https://identity.xero.com/*' => Http::response(xeroTokens('2')),
        'https://api.xero.com/*' => fn (Request $request) => $request->hasHeader('Authorization', 'Bearer token-2') ? Http::response(['Accounts' => [], 'TaxRates' => []]) : Http::response(['Title' => 'Unauthorized'], 401),
    ]);

    app(XeroAccounting::class)->choices();

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Active);
});

it('needs a new sign-in when Xero ended this one', function () {
    $connection = FakeXero::connect();
    $connection->update(['token_expires_at' => now()->subHour()]);
    Http::fake(['https://identity.xero.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

    expect(fn () => app(XeroAccounting::class)->choices())->toThrow(AccountingUnavailable::class);
    expect($connection->refresh()->status)->toBe(ConnectionStatus::Revoked)->and(app(XeroAccounting::class)->isAvailable())->toBeFalse();
});

it('checks the connection', function (int $status, ConnectionStatus $expected) {
    $connection = FakeXero::connect();
    Http::fake(['https://api.xero.com/*' => Http::response([], $status)]);

    app(CheckConnection::class)->handle($connection);

    expect($connection->refresh()->status)->toBe($expected);
})->with([
    'works' => [200, ConnectionStatus::Active],
    'out of calls for today' => [429, ConnectionStatus::Active],
    'disconnected at Xero' => [403, ConnectionStatus::Error],
]);

it('disconnects this organisation at Xero', function () {
    $connection = FakeXero::connect();
    Http::fake(['https://api.xero.com/connections' => Http::response(ORGANISATIONS), 'https://api.xero.com/connections/connection-1' => Http::response(null, 204)]);

    $this->actingAs(adminUser())->delete(route('integrations.connections.destroy', $connection))->assertRedirect();

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Disconnected);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE' && str_ends_with($request->url(), '/connections/connection-1'));
});
