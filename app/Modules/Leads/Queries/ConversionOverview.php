<?php

namespace App\Modules\Leads\Queries;

use App\Models\User;
use App\Modules\Leads\Contracts\AdConversions;
use App\Modules\Leads\Models\AdConversionRecord;
use App\Modules\Pipelines\Enums\StageType;
use App\Modules\Pipelines\Models\PipelineStage;
use Illuminate\Support\Facades\Auth;

/**
 * What the settings page about conversion events shows beside its form
 * (DES-0036, #10): where they go, the stages to choose from, and the last
 * ones.
 */
class ConversionOverview
{
    private const int RECENT = 20;

    public function __construct(private readonly ConversionPlatforms $platforms) {}

    /**
     * @return array{platforms: list<string>, connectUrl: string|null, stages: list<array{value: int, label: string, pipeline: string}>, recent: list<array<string, mixed>>}
     */
    public function handle(): array
    {
        $user = Auth::user();

        return [
            'platforms' => array_map(fn (AdConversions $platform): string => $platform->label(), $this->platforms->available()),
            'connectUrl' => $user?->can('integrations.connection.manage') === true ? route('integrations.connections.index', absolute: false) : null,
            'stages' => $this->stages(),
            'recent' => $user instanceof User ? $this->recent($user) : [],
        ];
    }

    /**
     * The open stages: a won deal is reported by itself.
     *
     * @return list<array{value: int, label: string, pipeline: string}>
     */
    private function stages(): array
    {
        $stages = PipelineStage::query()
            ->with('pipeline')
            ->where('type', StageType::Open)
            ->whereNull('archived_at')
            ->whereHas('pipeline', fn ($pipeline) => $pipeline->whereNull('archived_at'))
            ->orderBy('pipeline_id')
            ->orderBy('position')
            ->get();

        return array_values($stages->map(fn (PipelineStage $stage): array => [
            'value' => $stage->id,
            'label' => $stage->name,
            'pipeline' => $stage->pipeline->name,
        ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recent(User $user): array
    {
        return array_values(AdConversionRecord::query()->with('deal')->latest('id')->limit(self::RECENT)->get()->map(function (AdConversionRecord $record) use ($user): array {
            $mayView = ! $record->deal->trashed() && $user->can('view', $record->deal);

            return [
                'id' => $record->id,
                'event' => __($record->event->label()),
                'status' => $record->status->value,
                'statusLabel' => __($record->status->label()),
                'error' => $record->error,
                'occurredAt' => $record->occurred_at->toIso8601String(),
                'deal' => $mayView ? ['title' => $record->deal->title, 'url' => route('deals.show', $record->deal, absolute: false)] : null,
            ];
        })->all());
    }
}
