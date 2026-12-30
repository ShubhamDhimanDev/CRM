<?php

use App\Models\User;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Team;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CommittedData;

/*
| Who may see and change which quotes (TASK-0115): the grants a new install
| gives each role, and every way a quote can be read.
*/

beforeEach(function () {
    CommittedData::begin();
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
});

afterEach(fn () => CommittedData::end());

it('limits every permission on a quote to its scope', function (string $permission) {
    $make = fn (User $owner, Team $team): Quote => Quote::factory()->forDeal(Deal::factory()->ownedBy($owner, $team)->create())->create();

    assertOwnScopeHidesOtherUsersRecords($permission, $make);
    assertTeamScopeHidesOtherTeamsRecords($permission, $make);
})->with([Quote::VIEW_PERMISSION, Quote::UPDATE_PERMISSION, Quote::SEND_PERMISSION]);

it('gives each role the quotes it works with', function (DefaultRole $role, array $view, array $update, array $send) {
    $user = MoneyFixtures::user($role);
    $quotes = MoneyFixtures::spread($user, fn (Deal $deal): Quote => MoneyFixtures::quote($deal));
    $allowed = fn (string $ability): array => array_keys(array_filter($quotes, fn (Quote $quote): bool => $user->can($ability, $quote)));

    expect($allowed('view'))->toBe($view)
        ->and($allowed('update'))->toBe($update)
        ->and($allowed('send'))->toBe($send);
})->with([
    'owner' => [DefaultRole::Owner, ['own', 'team', 'other'], ['own', 'team', 'other'], ['own', 'team', 'other']],
    'admin' => [DefaultRole::Admin, ['own', 'team', 'other'], ['own', 'team', 'other'], ['own', 'team', 'other']],
    'manager' => [DefaultRole::Manager, ['own', 'team'], ['own', 'team'], ['own', 'team']],
    'agent' => [DefaultRole::Agent, ['own'], ['own'], ['own']],
    'accounts' => [DefaultRole::Accounts, ['own', 'team', 'other'], [], []],
    'field technician' => [DefaultRole::FieldTechnician, [], [], []],
]);

it('hides the quotes of others wherever quotes are read', function (DefaultRole $role, array $visible) {
    $user = MoneyFixtures::user($role);
    $quotes = MoneyFixtures::spread($user, function (Deal $deal): Quote {
        $deal->update(['title' => 'Zebra fleet']);

        return MoneyFixtures::quote($deal);
    });
    $expected = array_values(array_map(fn (string $key): string => $quotes[$key]->number, $visible));
    sort($expected);
    $sorted = function (array $numbers): array {
        sort($numbers);

        return $numbers;
    };
    $this->actingAs($user);

    $rows = $this->get(route('quotes.index'))->assertOk()->inertiaProps('rows.data');
    $search = $this->getJson(route('platform.search', ['term' => 'zebra', 'only' => Quote::ALIAS]))->assertOk()->json('groups.0.results') ?? [];
    $byNumber = $this->getJson(route('platform.search', ['term' => $quotes['other']->number, 'only' => Quote::ALIAS]))->json('groups.0.results') ?? [];
    $export = $this->post(route('quotes.export'))->assertOk()->streamedContent();

    expect($sorted(array_map(fn (array $row): string => $row['cells']['number'], $rows)))->toBe($expected)
        ->and($sorted(array_column($search, 'title')))->toBe($expected)
        ->and(count($byNumber))->toBe(in_array('other', $visible, true) ? 1 : 0);

    foreach ($quotes as $key => $quote) {
        $isVisible = in_array($key, $visible, true);
        expect(str_contains($export, $quote->number))->toBe($isVisible);
        $this->get(route('quotes.show', $quote))->assertStatus($isVisible ? 200 : 403);
        $this->get(route('quotes.pdf', $quote))->assertStatus($isVisible ? 200 : 403);
    }
})->with([
    'manager' => [DefaultRole::Manager, ['own', 'team']],
    'agent' => [DefaultRole::Agent, ['own']],
    'accounts' => [DefaultRole::Accounts, ['own', 'team', 'other']],
]);

it('refuses every change to the quote of somebody else', function (string $method, string $route, array $form) {
    $user = MoneyFixtures::user(DefaultRole::Agent);
    $quote = MoneyFixtures::spread($user, fn (Deal $deal): Quote => MoneyFixtures::quote($deal))['team'];

    $this->actingAs($user)->{$method}(route($route, $quote), $form)->assertForbidden();

    expect($quote->refresh())->status->toBe(QuoteStatus::Draft)->title->toBeNull()
        ->and(Quote::query()->count())->toBe(3);
})->with([
    'edit page' => ['get', 'quotes.edit', []],
    'save' => ['put', 'quotes.update', ['title' => 'Taken', 'lines' => []]],
    'send' => ['post', 'quotes.send', []],
    'resend' => ['post', 'quotes.resend', []],
    'revise' => ['post', 'quotes.revise', []],
    'cancel' => ['post', 'quotes.cancel', []],
]);

it('calculates no preview on the quote of somebody else', function () {
    $user = MoneyFixtures::user(DefaultRole::Agent);
    $quote = MoneyFixtures::quote();

    $this->actingAs($user)->postJson(route('quotes.calculate'), ['quote_id' => $quote->id, 'lines' => []])->assertForbidden();
});

it('writes quotes only for a role that may, on a deal it sees', function (DefaultRole $role, string $deal, int $status) {
    $user = MoneyFixtures::user($role);
    $deals = MoneyFixtures::spread($user, fn (Deal $deal): Deal => $deal);

    $this->actingAs($user)->post(route('quotes.store', $deals[$deal]))->assertStatus($status);

    expect(Quote::query()->count())->toBe($status === 302 ? 1 : 0);
})->with([
    'agent, own deal' => [DefaultRole::Agent, 'own', 302],
    'agent, deal of a colleague' => [DefaultRole::Agent, 'team', 403],
    'manager, deal of the team' => [DefaultRole::Manager, 'team', 302],
    'manager, deal of another team' => [DefaultRole::Manager, 'other', 403],
    'accounts' => [DefaultRole::Accounts, 'own', 403],
    'field technician' => [DefaultRole::FieldTechnician, 'own', 403],
]);

it('shows on a deal only the quotes the user may see', function () {
    $user = MoneyFixtures::user(DefaultRole::Agent);
    $deal = Deal::factory()->ownedBy($user)->create();
    $own = MoneyFixtures::quote($deal);
    // An accepted quote stays with who sold it when the deal changes hands.
    $former = Quote::factory()->forDeal($deal)->accepted()->create(['owner_id' => User::factory()]);

    $panel = collect(app(DealPanelRegistry::class)->forDeal($deal, $user))->firstWhere('key', 'quotes.deal_quotes');

    expect(array_column($panel['props']['quotes'], 'id'))->toBe([$own->id])
        ->and($panel['props'])->total->toBe(1)->canCreate->toBeTrue();
    $this->actingAs($user)->get(route('quotes.show', $former))->assertForbidden();
});

it('hides cost prices and the margin from who may not see them', function (bool $seesCost) {
    $permissions = [Quote::VIEW_PERMISSION.'.all', Quote::UPDATE_PERMISSION.'.all', CatalogueItem::VIEW_PERMISSION];
    $user = userWithPermissions($seesCost ? [...$permissions, CatalogueItem::VIEW_COST_PERMISSION] : $permissions);
    $quote = MoneyFixtures::quote();
    $this->actingAs($user);

    foreach (['quotes.show', 'quotes.edit'] as $route) {
        $props = json_encode($this->get(route($route, $quote))->assertOk()->inertiaPage()['props']);
        expect(str_contains($props, '37.13'))->toBe($seesCost)
            ->and(str_contains($props, 'costPrice'))->toBe($seesCost)
            ->and(str_contains($props, 'margin'))->toBe($seesCost);
    }

    $line = MoneyFixtures::line(['id' => $quote->lines()->sole()->id]);
    $preview = $this->postJson(route('quotes.calculate'), ['quote_id' => $quote->id, 'lines' => [$line]])->assertOk();
    expect(array_key_exists('margin', $preview->json('totals')))->toBe($seesCost)
        ->and($this->post(route('quotes.export'))->streamedContent())->not->toContain('37.13');
})->with(['with the permission' => true, 'without' => false]);

it('lets nobody without the permission enter a cost price, and keeps the stored one', function () {
    $user = userWithPermissions([Quote::VIEW_PERMISSION.'.all', Quote::UPDATE_PERMISSION.'.all']);
    $quote = MoneyFixtures::quote();
    $line = MoneyFixtures::line(['id' => $quote->lines()->sole()->id]);

    $this->actingAs($user)->put(route('quotes.update', $quote), ['lines' => [[...$line, 'cost_price' => '1']]])->assertSessionHasErrors('lines.0.cost_price');
    $this->put(route('quotes.update', $quote), ['lines' => [$line]])->assertSessionHasNoErrors();

    expect($quote->lines()->sole()->cost_price->storageValue())->toBe('37.1300');
});

it('sends guests to the sign-in page', function () {
    $this->get(route('quotes.index'))->assertRedirect(route('login'));
    $this->get(route('quotes.pdf', MoneyFixtures::quote()))->assertRedirect(route('login'));
});

it('answers 404 while Quotes is switched off, also on the link of a customer', function () {
    $quote = MoneyFixtures::quote();
    $quote->update(['status' => QuoteStatus::Sent]);
    $link = MoneyFixtures::link($quote);

    foreach (['accounting', 'payments', 'billing', 'quotes'] as $module) {
        app(SetModuleEnabled::class)->handle(null, $module, false);
    }

    $this->actingAs(MoneyFixtures::user(DefaultRole::Owner))->get(route('quotes.show', $quote))->assertNotFound();
    $this->get($link->url())->assertGone();
});
