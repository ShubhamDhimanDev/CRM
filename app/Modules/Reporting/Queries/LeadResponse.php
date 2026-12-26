<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Reporting\Data\ReportPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How fast leads are answered: the average time from a lead's arrival to the
 * first contact (DES-0007 "First response").
 *
 * Only leads a customer sent, from a website form or an ad. A lead typed in
 * by staff or imported says nothing about how long the customer waited.
 */
class LeadResponse
{
    public function __construct(private readonly DealSums $deals) {}

    /**
     * Over the leads that came in during the period.
     *
     * @return array{averageSeconds: int|null, answered: int, waiting: int}
     */
    public function handle(User $user, ReportPeriod $period): array
    {
        $row = $this->sentIn($user, $period)
            ->whereNotNull('first_contacted_at')
            ->toBase()
            ->selectRaw(match (DB::connection()->getDriverName()) {
                'sqlite' => "count(*) as answered, avg(max(0, strftime('%s', first_contacted_at) - strftime('%s', created_at))) as seconds",
                default => 'count(*) as answered, avg(greatest(0, timestampdiff(second, created_at, first_contacted_at))) as seconds',
            })
            ->first();
        $answered = (int) ($row->answered ?? 0);

        return [
            'averageSeconds' => $answered === 0 ? null : (int) round((float) ($row->seconds ?? 0)),
            'answered' => $answered,
            'waiting' => $this->sentIn($user, $period)->where('status', DealStatus::Open)->whereNull('first_contacted_at')->count(),
        ];
    }

    /**
     * @return Builder<Deal>
     */
    private function sentIn(User $user, ReportPeriod $period): Builder
    {
        $online = LeadSource::query()->whereIn('type', [SourceType::Form, SourceType::AdPlatform])->select('id');

        return $this->deals->visibleTo($user)
            ->where('created_at', '>=', $period->from)
            ->where('created_at', '<', $period->until)
            ->whereIn('id', LeadAttribution::query()->whereIn('source_id', $online)->select('deal_id'));
    }
}
