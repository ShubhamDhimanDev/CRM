<?php

namespace App\Modules\Catalogue\Data;

use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Enums\PromotionScope;

/**
 * A promotion as entered, for `SavePromotion`. Numbers are decimal strings.
 */
final readonly class PromotionData
{
    /**
     * @param  string  $startsOn  `Y-m-d`
     * @param  string|null  $endsOn  The last day, or null for none
     * @param  list<int>  $itemIds  For the scope `items`
     */
    public function __construct(
        public string $name,
        public PromotionKind $kind,
        public PromotionScope $scope,
        public string $startsOn,
        public ?string $endsOn = null,
        public bool $isActive = true,
        public ?string $buyQuantity = null,
        public ?string $payQuantity = null,
        public ?string $amountOff = null,
        public ?string $percent = null,
        public array $itemIds = [],
    ) {}
}
