<?php

namespace App\Modules\Leads\Data;

/**
 * A band of scores, such as Hot (DES-0021 "Scoring", #18): it holds the
 * leads from `minScore` up to the next band.
 */
final readonly class ScoreBand
{
    /**
     * @param  bool  $alertsManagers  Whether the managers are told when a lead gets into it (#25)
     */
    public function __construct(
        public string $key,
        public string $label,
        public int $minScore,
        public bool $alertsManagers,
    ) {}

    /**
     * @return array{key: string, label: string, min_score: int, alerts_managers: bool}
     */
    public function toArray(): array
    {
        return ['key' => $this->key, 'label' => $this->label, 'min_score' => $this->minScore, 'alerts_managers' => $this->alertsManagers];
    }
}
