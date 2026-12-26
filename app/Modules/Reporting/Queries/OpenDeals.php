<?php

namespace App\Modules\Reporting\Queries;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Database\Eloquent\Builder;

/**
 * The open deals of the user and what they are worth, in all and by stage.
 */
class OpenDeals
{
    public function __construct(private readonly DealSums $deals) {}

    /**
     * @return array{count: int, value: string}
     */
    public function total(User $user): array
    {
        return $this->deals->of($this->deals->visibleTo($user)->where('status', DealStatus::Open));
    }

    /**
     * Every pipeline in use with its open stages in board order, also those
     * without deals. An archived pipeline or stage is there while it still
     * holds open deals.
     *
     * @return list<array{id: int, name: string, stages: list<array{id: int, name: string, count: int, value: string}>}>
     */
    public function byStage(User $user): array
    {
        $rows = $this->deals->visibleTo($user)
            ->where('status', DealStatus::Open)
            ->toBase()
            ->selectRaw('stage_id, count(*) as deal_count, sum(value) as value_sum')
            ->groupBy('stage_id')
            ->get()
            ->keyBy('stage_id');

        $stages = PipelineStage::query()
            ->where('type', StageType::Open)
            ->where(fn (Builder $query): Builder => $query
                ->whereIn('id', $rows->keys()->all())
                ->orWhere(fn (Builder $active): Builder => $active
                    ->whereNull('archived_at')
                    ->whereIn('pipeline_id', Pipeline::query()->whereNull('archived_at')->select('id'))))
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy('pipeline_id');

        $pipelines = [];

        foreach (Pipeline::query()->whereKey($stages->keys()->all())->orderBy('position')->orderBy('id')->get() as $pipeline) {
            $shown = [];

            foreach ($stages->get($pipeline->id, []) as $stage) {
                $shown[] = ['id' => $stage->id, 'name' => $stage->name, ...$this->deals->sumOf($rows->get($stage->id))];
            }

            $pipelines[] = ['id' => $pipeline->id, 'name' => $pipeline->name, 'stages' => $shown];
        }

        return $pipelines;
    }
}
