<?php

namespace App\Modules\Leads\Queries;

use App\Models\User;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\FilterOperator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The latest open deals a user may see, for the "New leads" section of the
 * dashboard.
 */
class NewLeads
{
    public const int LIMIT = 24;

    public function __construct(
        private readonly Settings $settings,
        private readonly ScoreForDeal $scoreForDeal,
    ) {}

    /**
     * @return array{plural: string, total: int, url: string, leads: list<array{id: int, title: string, contact: string, stage: string, source: string|null, band: array{key: string, label: string, rank: int}|null, isIncomplete: bool, priority: string, value: string|null, createdAt: string|null}>}
     */
    public function handle(User $user): array
    {
        $deals = $this->openDealsOf($user)
            ->with(['contact:id,display_name,deleted_at', 'stage:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
        $attributions = LeadAttribution::query()
            ->whereIn('deal_id', $deals->modelKeys())
            ->with('source:id,name')
            ->get(['id', 'deal_id', 'source_id', 'is_incomplete'])
            ->keyBy('deal_id');
        $bands = $this->scoreForDeal->isOn() ? LeadScore::query()->whereIn('deal_id', $deals->modelKeys())->pluck('band', 'deal_id') : collect();
        $leads = [];

        foreach ($deals as $deal) {
            $leads[] = [
                'id' => $deal->id,
                'title' => $deal->title,
                'contact' => $deal->contact->display_name,
                'stage' => $deal->stage->name,
                'source' => $attributions->get($deal->id)?->source->name,
                'band' => $bands->has($deal->id) ? $this->scoreForDeal->badge((string) $bands->get($deal->id)) : null,
                'isIncomplete' => $attributions->get($deal->id)->is_incomplete ?? false,
                'priority' => $deal->priority->value,
                'value' => $deal->value?->storageValue(),
                'createdAt' => $deal->created_at?->toIso8601String(),
            ];
        }

        return [
            'plural' => $this->settings->get(PipelineLabelsSettings::class)->plural,
            'total' => count($leads) < self::LIMIT ? count($leads) : $this->openDealsOf($user)->count(),
            'url' => route('deals.index', ['filters' => [
                ['filter' => 'status', 'operator' => FilterOperator::IsAnyOf->value, 'value' => [DealStatus::Open->value]],
            ]], absolute: false),
            'leads' => $leads,
        ];
    }

    /**
     * @return Builder<Deal>
     */
    private function openDealsOf(User $user): Builder
    {
        return Deal::query()->visibleTo($user, Deal::VIEW_PERMISSION)->where('status', DealStatus::Open);
    }
}
