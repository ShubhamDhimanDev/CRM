<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Data\ItemData;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replaces the details of a product or service. Quotes and invoices keep the
 * price they were written with (DES-0009 T2). Audited through
 * `RecordsAudit`; a save that changes nothing records nothing. The caller
 * authorises as for `CreateItem`.
 */
class UpdateItem
{
    public function __construct(private readonly ItemRules $rules) {}

    /**
     * @throws ValidationException keyed by column
     */
    public function handle(?User $actor, CatalogueItem $item, ItemData $data): CatalogueItem
    {
        try {
            return DB::transaction(function () use ($actor, $item, $data): CatalogueItem {
                $item = CatalogueItem::query()->lockForUpdate()->findOrFail($item->id);
                $item->fill($this->rules->attributes($data, $item));

                if ($item->isDirty()) {
                    $item->updated_by = $actor?->id;
                    $item->save();
                }

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            throw ItemRules::skuTaken();
        }
    }
}
