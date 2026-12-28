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
        return ['count' => (int) ($row->deal_count ?? 0), 'value' => $this->money($row?->value_sum)->storageValue()];
    }

    /**
     * An amount the database added up; null when there was nothing to add.
     */
    public function money(mixed $sum): Money
    {
        return Money::of(match (true) {
            // SQLite sums decimals as floats; MySQL returns the exact decimal string.
            is_float($sum) => sprintf('%.4F', $sum),
            is_int($sum), is_string($sum) && is_numeric($sum) => $sum,
            default => 0,
        });
    }
}
