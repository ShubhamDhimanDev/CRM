<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Catalogue\Enums\ItemType;

/**
 * A catalogue item as entered (DES-0009 "Catalogue"), for `CreateItem` and
 * `UpdateItem`. Prices are decimal strings, never floats.
 */
final readonly class ItemData
{
    /**
     * @param  string|null  $taxRateKey  Null means the default tax rate
     * @param  bool  $includesCost  False leaves the cost price as it is, for a user who may not see it
     */
    public function __construct(
        public ItemType $type,
        public string $name,
        public string $sellPrice,
        public ?string $sku = null,
        public ?string $description = null,
        public ?string $unit = null,
        public ?string $taxRateKey = null,
        public bool $isActive = true,
        public bool $includesCost = false,
        public ?string $costPrice = null,
    ) {}
}
