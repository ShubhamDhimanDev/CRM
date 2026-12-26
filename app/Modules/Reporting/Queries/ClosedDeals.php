<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Reporting\Data\ReportPeriod;
use Illuminate\Database\Eloquent\Builder;

/**
 * Won and lost deals by the day they were closed. Won revenue is the final
 * value of the won deals, not what was invoiced or paid.
 */
class ClosedDeals
{
    public function __construct(private readonly DealSums $deals) {}

    /**
     * @return array{count: int, value: string}
     */
    public function won(User $user, ReportPeriod $period): array
    {
        return $this->deals->of($this->closedIn($user, $period, DealStatus::Won));
    }

    /**
     * How many of the deals closed in the period were won. Open deals do not
     * count, because nobody knows yet how they end.
     *
     * @return array{won: int, closed: int, rate: float|null}
     */
    public function conversion(User $user, ReportPeriod $period): array
    {
        $won = $this->closedIn($user, $period, DealStatus::Won)->count();
        $closed = $won + $this->closedIn($user, $period, DealStatus::Lost)->count();

        return ['won' => $won, 'closed' => $closed, 'rate' => $closed === 0 ? null : round($won / $closed, 4)];
    }

    /**
     * @return Builder<Deal>
     */
    private function closedIn(User $user, ReportPeriod $period, DealStatus $status): Builder
    {
        return $this->deals->visibleTo($user)
            ->where('status', $status)
            ->where('closed_at', '>=', $period->from)
            ->where('closed_at', '<', $period->until);
    }
}
