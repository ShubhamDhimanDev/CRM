<?php

use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    $this->actingAs(MoneyFixtures::user(DefaultRole::Admin));
});

/**
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function promotionForm(array $values = []): array
{
    return ['name' => 'Tyre week', 'kind' => 'buy_pay', 'buy_quantity' => '4', 'pay_quantity' => '3', 'amount_off' => null, 'percent' => null, 'scope' => 'all', 'item_ids' => [], 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-30', 'is_active' => true, ...$values];
}

it('adds a promotion for chosen items and changes it to another kind', function () {
    $item = CatalogueItem::factory()->create();

    $this->post(route('catalogue.promotions.store'), promotionForm(['scope' => 'items', 'item_ids' => [$item->id]]))->assertRedirect(route('catalogue.promotions.index'))->assertSessionHasNoErrors();

    $promotion = Promotion::query()->sole();
    expect($promotion)->buy_quantity->toBe(4)->pay_quantity->toBe(3)
        ->and($promotion->items->modelKeys())->toBe([$item->id])
        ->and(AuditLog::query()->where('event', 'catalogue.promotion.items_changed')->count())->toBe(1);

    $this->put(route('catalogue.promotions.update', $promotion), promotionForm(['kind' => 'first_order', 'percent' => '10', 'scope' => 'items', 'item_ids' => [$item->id]]))->assertSessionHasNoErrors();

    expect($promotion->refresh())
        ->kind->toBe(PromotionKind::FirstOrder)
        ->percent->toBe('10.0000')
        ->buy_quantity->toBeNull()
        ->scope->value->toBe('all')
        ->and($promotion->items()->count())->toBe(0);
});

it('refuses a promotion that cannot be right', function (array $values, string $field) {
    $this->post(route('catalogue.promotions.store'), promotionForm($values))->assertSessionHasErrors($field);

    expect(Promotion::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => ' '], 'name'],
    'nothing free' => [['pay_quantity' => '4'], 'pay_quantity'],
    'all free' => [['pay_quantity' => '0'], 'pay_quantity'],
    'no quantity' => [['buy_quantity' => null], 'buy_quantity'],
    'half a tyre' => [['buy_quantity' => '4.5'], 'buy_quantity'],
    'no amount' => [['kind' => 'amount_off'], 'amount_off'],
    'amount of zero' => [['kind' => 'amount_off', 'amount_off' => '0'], 'amount_off'],
    'part of a cent' => [['kind' => 'amount_off', 'amount_off' => '1.005'], 'amount_off'],
    'more than everything' => [['kind' => 'first_order', 'percent' => '101'], 'percent'],
    'ends before it starts' => [['ends_on' => '2026-05-31'], 'ends_on'],
    'no items chosen' => [['scope' => 'items'], 'item_ids'],
    'unknown item' => [['scope' => 'items', 'item_ids' => [999]], 'item_ids'],
]);

it('says where each promotion stands today', function () {
    $this->travelTo('2026-06-15 12:00:00');
    Promotion::factory()->create(['name' => 'Off', 'is_active' => false]);
    Promotion::factory()->create(['name' => 'Ended', 'ends_on' => '2026-06-14']);
    Promotion::factory()->create(['name' => 'Scheduled', 'starts_on' => '2026-06-16']);
    Promotion::factory()->create(['name' => 'Last day', 'ends_on' => '2026-06-15']);

    $promotions = $this->get(route('catalogue.promotions.index'))->assertOk()->inertiaProps('promotions');

    expect(array_map(fn (array $promotion): array => [$promotion['name'], $promotion['status']['value']], $promotions))
        ->toBe([['Last day', 'running'], ['Scheduled', 'scheduled'], ['Ended', 'ended'], ['Off', 'off']]);
});

it('lets only those change promotions who may', function (DefaultRole $role) {
    $promotion = Promotion::factory()->create();
    $this->actingAs(MoneyFixtures::user($role));

    $this->get(route('catalogue.promotions.index'))->assertOk();
    $this->post(route('catalogue.promotions.store'), promotionForm())->assertForbidden();
    $this->put(route('catalogue.promotions.update', $promotion), promotionForm())->assertForbidden();
})->with([DefaultRole::Manager, DefaultRole::Accounts, DefaultRole::Agent]);
