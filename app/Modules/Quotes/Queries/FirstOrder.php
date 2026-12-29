<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;

/**
 * Whether a quote is for a customer who has not ordered before (DES-0027):
 * no other deal of the contact was won, and no quote on another deal was
 * accepted. Quotes on the same deal are the same order.
 */
class FirstOrder
{
    public function isFirst(Quote $quote): bool
    {
        return Deal::query()->where('contact_id', $quote->contact_id)->whereKeyNot($quote->deal_id)->where('status', DealStatus::Won)->doesntExist()
            && Quote::query()->where('contact_id', $quote->contact_id)->where('deal_id', '!=', $quote->deal_id)->where('status', QuoteStatus::Accepted)->doesntExist();
    }
}
