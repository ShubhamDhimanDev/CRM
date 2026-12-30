<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Queries\ProductFinder;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Models\LeadProduct;
use App\Modules\Leads\Queries\FormFinder;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Support\Str;

/**
 * Keeps the products a customer asked about with their deal (DES-0032, #3).
 * A later enquiry adds to them. A product named by a website that is not in
 * the catalogue is kept by its name; an id that is not offered is left out.
 * `CaptureLead` calls it in its transaction.
 */
class RecordLeadProducts
{
    /**
     * The most one enquiry can name; the rest is left out.
     */
    public const int PRODUCTS_MAX = 20;

    /**
     * The most one deal keeps, over all enquiries.
     */
    private const int PER_DEAL_MAX = 100;

    public function __construct(
        private readonly FormFinder $formFinder,
        private readonly ProductFinder $productFinder,
    ) {}

    /**
     * @return list<string> The names of the products this enquiry is about
     */
    public function handle(Deal $deal, LeadData $lead): array
    {
        $ids = array_slice($lead->productIds, 0, self::PRODUCTS_MAX);
        $named = array_slice(array_unique(array_filter(array_map(Str::squish(...), $lead->productNames))), 0, self::PRODUCTS_MAX);

        if ($ids === [] && $named === []) {
            return [];
        }

        $hasCatalogue = $this->formFinder->isAvailable();
        $rows = array_map($this->rowOf(...), $hasCatalogue ? $this->productFinder->byIds($ids) : []);

        foreach ($named as $name) {
            $item = $hasCatalogue ? $this->productFinder->byName($name) : null;
            $rows[] = $item === null ? ['catalogue_item_id' => null, 'name' => mb_substr($name, 0, LeadProduct::NAME_MAX)] : $this->rowOf($item);
        }

        $known = LeadProduct::query()->where('deal_id', $deal->id)->get()->map($this->keyOf(...))->all();
        $names = [];

        foreach ($rows as $row) {
            $key = $this->keyOf($row);
            $names[$key] = $row['name'];

            if (! in_array($key, $known, true) && count($known) < self::PER_DEAL_MAX) {
                $known[] = $key;
                LeadProduct::query()->create([...$row, 'deal_id' => $deal->id, 'created_at' => now()]);
            }
        }

        return array_values($names);
    }

    /**
     * @return array{catalogue_item_id: int, name: string}
     */
    private function rowOf(CatalogueItem $item): array
    {
        return ['catalogue_item_id' => $item->id, 'name' => $item->name];
    }

    /**
     * @param  LeadProduct|array{catalogue_item_id: int|null, name: string}  $product
     */
    private function keyOf(LeadProduct|array $product): string
    {
        return $product['catalogue_item_id'] === null ? 'name:'.mb_strtolower((string) $product['name']) : 'item:'.$product['catalogue_item_id'];
    }
}
