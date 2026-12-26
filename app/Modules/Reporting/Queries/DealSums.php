<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Money;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

/**
 * The start of every sales figure: the deals the user may see, and how a set
 * of them is counted and added up in the database.
 */
class DealSums
{
    /**
     * @return Builder<Deal>
     */
    public function visibleTo(User $user): Builder
    {
        return Deal::query()->visibleTo($user, Deal::VIEW_PERMISSION);
    }

    /**
     * @param  Builder<Deal>  $deals
     * @return array{count: int, value: string}
     */
    public function of(Builder $deals): array
    {
        $row = $deals->toBase()->selectRaw('count(*) as deal_count, sum(value) as value_sum')->first();

        return $this->sumOf($row);
    }

    /**
     * A row with `deal_count` and `value_sum`; null when no deal matched.
     *
     * @return array{count: int, value: string}
     */
    public function sumOf(?stdClass $row): array
    {
        // SQLite sums decimals as floats; MySQL returns the exact decimal string.
        $sum = is_float($row?->value_sum) ? sprintf('%.4F', $row->value_sum) : ($row->value_sum ?? 0);

        return ['count' => (int) ($row->deal_count ?? 0), 'value' => Money::of($sum)->storageValue()];
    }
}
