<?php

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Team;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CommittedData;

/*
| Who may see and change which invoices (TASK-0115): the grants a new install
| gives each role, and every way an invoice can be read.
*/

beforeEach(function () {
    CommittedData::begin();
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
});

afterEach(fn () => CommittedData::end());

it('limits every permission on an invoice to its scope', function (string $permission) {
    $make = fn (User $owner, Team $team): Invoice => Invoice::factory()->forDeal(Deal::factory()->ownedBy($owner, $team)->create())->create();

    assertOwnScopeHidesOtherUsersRecords($permission, $make);
    assertTeamScopeHidesOtherTeamsRecords($permission, $make);
})->with([Invoice::VIEW_PERMISSION, Invoice::UPDATE_PERMISSION, Invoice::ISSUE_PERMISSION, Invoice::SEND_PERMISSION, Invoice::VOID_PERMISSION, Invoice::EXPORT_PERMISSION]);

it('gives each role the invoices it works with', function (DefaultRole $role, array $expected) {
    $user = MoneyFixtures::user($role);
    $invoices = MoneyFixtures::spread($user, fn (Deal $deal): Invoice => MoneyFixtures::invoice($deal));
    $allowed = [];

    foreach (['view', 'update', 'issue', 'send', 'void'] as $ability) {
        $allowed[$ability] = array_keys(array_filter($invoices, fn (Invoice $invoice): bool => $user->can($ability, $invoice)));
    }

    expect($allowed)->toBe($expected);
})->with(function (): array {
    $all = ['own', 'team', 'other'];
    $team = ['own', 'team'];

    return [
        'owner' => [DefaultRole::Owner, ['view' => $all, 'update' => $all, 'issue' => $all, 'send' => $all, 'void' => $all]],
        'admin' => [DefaultRole::Admin, ['view' => $all, 'update' => $all, 'issue' => $all, 'send' => $all, 'void' => $all]],
        'accounts' => [DefaultRole::Accounts, ['view' => $all, 'update' => $all, 'issue' => $all, 'send' => $all, 'void' => $all]],
        'manager' => [DefaultRole::Manager, ['view' => $team, 'update' => $team, 'issue' => $team, 'send' => $team, 'void' => []]],
        'agent' => [DefaultRole::Agent, ['view' => ['own'], 'update' => [], 'issue' => [], 'send' => [], 'void' => []]],
        'field technician' => [DefaultRole::FieldTechnician, ['view' => [], 'update' => [], 'issue' => [], 'send' => [], 'void' => []]],
    ];
});

it('hides the invoices of others wherever invoices are read', function (DefaultRole $role, array $visible, int $exportStatus) {
    $user = MoneyFixtures::user($role);
    $invoices = MoneyFixtures::spread($user, function (Deal $deal): Invoice {
        $deal->update(['title' => 'Zebra fleet']);

        return MoneyFixtures::issuedInvoice($deal);
    });
    $expected = array_map(fn (string $key): string => $invoices[$key]->number, $visible);
    $this->actingAs($user);

    $rows = array_map(fn (array $row): string => $row['cells']['number'], $this->get(route('invoices.index'))->assertOk()->inertiaProps('rows.data'));
    $found = array_column($this->getJson(route('platform.search', ['term' => 'zebra', 'only' => Invoice::ALIAS]))->json('groups.0.results') ?? [], 'title');
    $foreign = $this->getJson(route('platform.search', ['term' => $invoices['other']->number, 'only' => Invoice::ALIAS]))->json('groups.0.results') ?? [];
    $export = $this->post(route('invoices.export'))->assertStatus($exportStatus);

    expect($rows)->toEqualCanonicalizing($expected)
        ->and($found)->toEqualCanonicalizing($expected)
        ->and(count($foreign))->toBe(in_array('other', $visible, true) ? 1 : 0);

    foreach ($invoices as $key => $invoice) {
        $status = in_array($key, $visible, true) ? 200 : 403;
        $this->get(route('invoices.show', $invoice))->assertStatus($status);
        $this->get(route('invoices.pdf', $invoice))->assertStatus($status);

        if ($exportStatus === 200) {
            expect(str_contains($export->streamedContent(), $invoice->number))->toBe($status === 200);
        }
    }
})->with([
    'accounts' => [DefaultRole::Accounts, ['own', 'team', 'other'], 200],
    'manager' => [DefaultRole::Manager, ['own', 'team'], 403],
    'agent' => [DefaultRole::Agent, ['own'], 403],
]);

it('exports only what the export permission reaches, although the list shows more', function () {
    $user = userWithPermissions([Invoice::VIEW_PERMISSION.'.all', Invoice::EXPORT_PERMISSION.'.own']);
    $invoices = MoneyFixtures::spread($user, fn (Deal $deal): Invoice => MoneyFixtures::issuedInvoice($deal));

    $file = $this->actingAs($user)->post(route('invoices.export'))->assertOk()->streamedContent();

    expect($file)->toContain($invoices['own']->number)
        ->not->toContain($invoices['team']->number)
        ->not->toContain($invoices['other']->number);
});

it('refuses an agent every change, also on the own invoice', function (string $method, string $route, array $form) {
    $user = MoneyFixtures::user(DefaultRole::Agent);
    $invoice = MoneyFixtures::invoice(Deal::factory()->ownedBy($user)->create());

    $this->actingAs($user)->{$method}(route($route, $invoice), $form)->assertForbidden();

    expect($invoice->refresh())->status->toBe(InvoiceStatus::Draft)->and($invoice->lines()->count())->toBe(1);
})->with([
    'edit page' => ['get', 'invoices.edit', []],
    'save' => ['put', 'invoices.update', ['lines' => []]],
    'calculate' => ['post', 'invoices.calculate', ['lines' => []]],
    'discard' => ['delete', 'invoices.destroy', []],
    'issue' => ['post', 'invoices.issue', []],
    'send' => ['post', 'invoices.send', []],
    'void' => ['post', 'invoices.void', ['reason' => 'Mistake']],
]);

it('refuses a manager the invoices of another team, and voiding', function () {
    $user = MoneyFixtures::user(DefaultRole::Manager);
    $drafts = MoneyFixtures::spread($user, fn (Deal $deal): Invoice => MoneyFixtures::invoice($deal));
    $this->actingAs($user);

    $this->post(route('invoices.issue', $drafts['other']))->assertForbidden();
    $this->post(route('invoices.issue', $drafts['team']))->assertSessionHasNoErrors();
    $this->post(route('invoices.void', $drafts['team']), ['reason' => 'Mistake'])->assertForbidden();

    expect($drafts['team']->refresh()->status)->toBe(InvoiceStatus::Issued)
        ->and($drafts['other']->refresh()->status)->toBe(InvoiceStatus::Draft);
});

it('writes invoices only for a role that may, on a deal it sees', function (DefaultRole $role, string $deal, int $status) {
    $user = MoneyFixtures::user($role);
    $deals = MoneyFixtures::spread($user, fn (Deal $deal): Deal => $deal);

    $this->actingAs($user)->post(route('invoices.store', $deals[$deal]))->assertStatus($status);

    expect(Invoice::query()->count())->toBe($status === 302 ? 1 : 0);
})->with([
    'accounts, any deal' => [DefaultRole::Accounts, 'other', 302],
    'manager, deal of the team' => [DefaultRole::Manager, 'team', 302],
    'manager, deal of another team' => [DefaultRole::Manager, 'other', 403],
    'agent' => [DefaultRole::Agent, 'own', 403],
]);

it('shows on a deal only the invoices the user may see', function () {
    $user = MoneyFixtures::user(DefaultRole::Agent);
    $deal = Deal::factory()->ownedBy($user)->create();
    $own = MoneyFixtures::issuedInvoice($deal);
    Invoice::factory()->forDeal($deal)->issued()->create(['owner_id' => User::factory()]);
    Invoice::factory()->forDeal($deal)->discarded()->create();

    $panel = collect(app(DealPanelRegistry::class)->forDeal($deal, $user))->firstWhere('key', 'billing.deal_invoices');

    expect(array_column($panel['props']['invoices'], 'id'))->toBe([$own->id])
        ->and($panel['props'])->total->toBe(1)->canCreate->toBeFalse();
});

it('hides cost prices from who may not see them', function (bool $seesCost) {
    $permissions = [Invoice::VIEW_PERMISSION.'.all', Invoice::UPDATE_PERMISSION.'.all', Invoice::EXPORT_PERMISSION.'.all'];
    $user = userWithPermissions($seesCost ? [...$permissions, CatalogueItem::VIEW_COST_PERMISSION] : $permissions);
    $invoice = MoneyFixtures::invoice();
    $this->actingAs($user);

    foreach (['invoices.show', 'invoices.edit'] as $route) {
        $props = json_encode($this->get(route($route, $invoice))->assertOk()->inertiaPage()['props']);
        expect(str_contains($props, '37.13'))->toBe($seesCost)->and(str_contains($props, 'costPrice'))->toBe($seesCost);
    }

    expect($this->post(route('invoices.export'))->streamedContent())->not->toContain('37.13');
})->with(['with the permission' => true, 'without' => false]);

it('answers 404 while Billing is switched off, also on the link of a customer', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $link = MoneyFixtures::link($invoice);
    app(SetModuleEnabled::class)->handle(null, 'accounting', false);
    app(SetModuleEnabled::class)->handle(null, 'payments', false);
    app(SetModuleEnabled::class)->handle(null, 'billing', false);

    $this->actingAs(MoneyFixtures::user(DefaultRole::Owner))->get(route('invoices.show', $invoice))->assertNotFound();
    $this->get($link->url())->assertGone();
});
