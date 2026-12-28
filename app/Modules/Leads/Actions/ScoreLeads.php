<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\ScoringRule;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\Enums\LeadResponse;
use App\Modules\Leads\Enums\ScoringRuleKind;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Leads\Queries\LeadResponses;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\JsonContent;
use Illuminate\Database\Eloquent\Collection;

/**
 * Works out how promising open deals are (DES-0021 "Scoring", #18) with the
 * rules of `leads.scoring`, and keeps the score, its band and what gave the
 * points. Closed deals keep the score they had. The only writer of
 * `lead_scores`, apart from the alert's time.
 *
 * A rule about a field, channel or source that is gone fits no lead.
 */
class ScoreLeads
{
    public function __construct(
        private readonly Settings $settings,
        private readonly CustomFields $customFields,
        private readonly LeadResponses $leadResponses,
    ) {}

    /**
     * @param  Collection<int, Deal>  $deals
     * @return list<int> The ids of the deals that got into a band the managers are told about
     */
    public function handle(Collection $deals): array
    {
        $settings = $this->settings->get(LeadScoringSettings::class);
        $deals = $deals->where('status', DealStatus::Open);

        if (! $settings->enabled || $deals->isEmpty()) {
            return [];
        }

        $deals->loadMissing(['customFieldValues', 'customFieldMultiValues']);

        $ids = array_values($deals->map(fn (Deal $deal): int => $deal->id)->all());
        $attributions = LeadAttribution::query()->with('source:id,name')->whereIn('deal_id', $ids)->get()->keyBy('deal_id');
        $scores = LeadScore::query()->whereIn('deal_id', $ids)->get()->keyBy('deal_id');
        $responses = $this->leadResponses->of($ids);
        $rows = [];
        $risen = [];

        foreach ($deals as $deal) {
            $reasons = $this->reasons($settings->rules, $deal, $attributions->get($deal->id), $responses[$deal->id] ?? []);
            $score = max(0, min(LeadScoringSettings::SCORE_MAX, array_sum(array_column($reasons, 'points'))));
            $band = $settings->bandFor($score);
            $current = $scores->get($deal->id);

            if ($current !== null && $current->score === $score && $current->band === $band->key && JsonContent::same($current->reasons, $reasons)) {
                continue;
            }

            $rows[] = ['deal_id' => $deal->id, 'score' => $score, 'band' => $band->key, 'reasons' => json_encode($reasons, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'scored_at' => now()];

            if ($band->alertsManagers && $current?->band !== $band->key && $current?->alerted_at === null) {
                $risen[] = $deal->id;
            }
        }

        if ($rows !== []) {
            LeadScore::query()->upsert($rows, ['deal_id'], ['score', 'band', 'reasons', 'scored_at']);
        }

        return $risen;
    }

    /**
     * @param  list<ScoringRule>  $rules
     * @param  list<LeadResponse>  $responses
     * @return list<array{label: string, points: int}>
     */
    private function reasons(array $rules, Deal $deal, ?LeadAttribution $attribution, array $responses): array
    {
        $values = $this->customFields->valuesFor($deal);
        $reasons = [];

        foreach ($rules as $rule) {
            $label = match ($rule->kind) {
                ScoringRuleKind::Channel => $attribution !== null && in_array($attribution->channel, $rule->values, true)
                    ? $this->settings->get(LeadChannelsSettings::class)->label($attribution->channel)
                    : null,
                ScoringRuleKind::Source => $attribution !== null && in_array((string) $attribution->source_id, $rule->values, true)
                    ? $attribution->source->name
                    : null,
                ScoringRuleKind::Response => $this->responseLabel($rule, $responses),
                ScoringRuleKind::Field => $this->fieldLabel($rule, $values[(string) $rule->field] ?? null),
            };

            if ($label !== null && $rule->points !== 0) {
                $reasons[] = ['label' => $label, 'points' => $rule->points];
            }
        }

        return $reasons;
    }

    /**
     * @param  list<LeadResponse>  $responses
     */
    private function responseLabel(ScoringRule $rule, array $responses): ?string
    {
        $response = array_find($responses, fn (LeadResponse $response): bool => in_array($response->value, $rule->values, true));

        if ($response === null) {
            return null;
        }

        return __($response->label());
    }

    /**
     * What the field says, such as "Urgency: Today"; null when it does not fit
     * the rule.
     */
    private function fieldLabel(ScoringRule $rule, mixed $value): ?string
    {
        $field = $rule->field === null || $value === null ? null : $this->customFields->field(Deal::ALIAS, $rule->field);

        if ($field === null) {
            return null;
        }

        if ($rule->atLeast !== null) {
            if (! is_numeric($value) || (float) $value < $rule->atLeast) {
                return null;
            }

            return __(':field: :number or more', ['field' => $field->label, 'number' => $rule->atLeast]);
        }

        $answers = is_bool($value) ? [$value ? '1' : '0'] : array_map(fn (mixed $item): string => is_scalar($item) ? (string) $item : '', is_array($value) ? $value : [$value]);
        $answer = array_find($answers, fn (string $answer): bool => in_array($answer, $rule->values, true));

        if ($answer === null) {
            return null;
        }

        $text = is_bool($value) ? ($value ? __('Yes') : __('No')) : ($field->optionLabel($answer) ?? $answer);

        return "{$field->label}: {$text}";
    }
}
