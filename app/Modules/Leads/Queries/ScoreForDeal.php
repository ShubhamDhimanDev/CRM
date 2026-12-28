<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Data\ScoreBand;
use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;

/**
 * A deal's score, for the "Lead score" panel of its page (DES-0021
 * "Scoring"). The caller checks that the user may view the deal.
 */
class ScoreForDeal
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Null while scoring is off or before the first score.
     *
     * @return array{score: int, band: array{key: string, label: string, rank: int}, reasons: list<array{label: string, points: int}>}|null
     */
    public function handle(Deal $deal): ?array
    {
        $score = $this->isOn() ? LeadScore::query()->where('deal_id', $deal->id)->first() : null;

        return $score === null ? null : ['score' => $score->score, 'band' => $this->badge($score->band), 'reasons' => $score->reasons];
    }

    public function isOn(): bool
    {
        return $this->settings->get(LeadScoringSettings::class)->enabled;
    }

    /**
     * How a band is shown. `rank` 0 is the highest band; one that was removed
     * since keeps its key as the name and ranks last.
     *
     * @return array{key: string, label: string, rank: int}
     */
    public function badge(string $key): array
    {
        $bands = $this->settings->get(LeadScoringSettings::class)->bands;
        $rank = array_find_key($bands, fn (ScoreBand $band): bool => $band->key === $key);

        return ['key' => $key, 'label' => $rank === null ? $key : $bands[$rank]->label, 'rank' => $rank ?? count($bands)];
    }
}
