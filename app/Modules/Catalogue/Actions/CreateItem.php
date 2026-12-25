<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Data\ItemData;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a product or service (DES-0009 "Catalogue", #38). Audited through
 * `RecordsAudit`. The caller authorises `catalogue.item.update`, and
 * `catalogue.item.view_cost` for a cost price; it saves custom field values
 * in the same transaction.
 */
class CreateItem
{
    public function __construct(private readonly ItemRules $rules) {}

    /**
     * @param  User|null  $actor  Null for system work
     *
     * @throws ValidationException keyed by column
     */
    public function handle(?User $actor, ItemData $data): CatalogueItem
    {
        try {
            return DB::transaction(fn (): CatalogueItem => CatalogueItem::query()->create([
                ...$this->rules->attributes($data),
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw ItemRules::skuTaken();
        }
    }
}
