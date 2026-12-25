<?php

namespace App\Modules\Catalogue\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A bulk price change was completed or stopped (DES-0009 "Catalogue"); its
 * status says which. Dispatched after the transaction commits. Carries the
 * id only.
 */
final readonly class CatalogueItemsRepriced
{
    use Dispatchable;

    public function __construct(public int $priceChangeId) {}
}
