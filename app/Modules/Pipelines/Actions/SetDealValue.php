<?php

namespace App\Modules\Pipelines\Actions;

use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\DB;

/**
 * Sets the value of a deal when something elsewhere settled it, such as an
 * accepted quote (DES-0009 "Quotes"). A closed deal keeps the value it was
 * closed with. `RecordsAudit` records the change.
 */
class SetDealValue
{
    /**
     * @param  Money  $value  In the install's price basis, with or without tax (DES-0009 M9)
     * @return bool Whether the value changed
     */
    public function handle(Deal $deal, Money $value): bool
    {
        $value = $value->rounded(Currency::install());

        return DB::transaction(function () use ($deal, $value): bool {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);

            if ($deal->status !== DealStatus::Open || $deal->value?->equals($value) === true) {
                return false;
            }

            $deal->value = $value;

            return $deal->save();
        });
    }
}
