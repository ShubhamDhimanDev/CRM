<?php

namespace App\Modules\Leads\Queries;

use App\Models\User;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\ItemDetails;
use App\Modules\Leads\Models\LeadProduct;
use App\Modules\Pipelines\Models\Deal;

/**
 * The products a customer asked about, for the "Asked about" panel of the
 * deal page (DES-0032). Price, stock and the link are for users who may see
 * the catalogue. The caller checks that the user may view the deal.
 */
class ProductsForDeal
{
    public function __construct(private readonly FormFinder $formFinder) {}

    /**
     * Null for a deal without products.
     *
     * @return array{products: list<array{id: int, name: string, isKnown: bool, item: array{id: int, sku: string|null, sellPrice: string, stock: array{onHand: string, level: string}|null, isOffered: bool}|null}>}|null
     */
    public function handle(Deal $deal, User $user): ?array
    {
        $products = LeadProduct::query()->with('item')->where('deal_id', $deal->id)->orderBy('id')->get();

        if ($products->isEmpty()) {
            return null;
        }

        $seesItems = $this->formFinder->isAvailable() && $user->can(CatalogueItem::VIEW_PERMISSION);

        return ['products' => array_values($products->map(fn (LeadProduct $product): array => [
            'id' => $product->id,
            'name' => $product->name,
            'isKnown' => $product->catalogue_item_id !== null,
            'item' => $seesItems && $product->item !== null ? [
                'id' => $product->item->id,
                'sku' => $product->item->sku,
                'sellPrice' => $product->item->sell_price->storageValue(),
                'stock' => ItemDetails::stock($product->item),
                'isOffered' => $product->item->is_active && ! $product->item->isArchived(),
            ] : null,
        ])->all())];
    }
}
