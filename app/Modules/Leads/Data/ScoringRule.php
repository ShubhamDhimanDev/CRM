<?php

namespace App\Modules\Leads\Data;

use App\Modules\Leads\Enums\ScoringRuleKind;

/**
 * What gives a lead points (DES-0021 "Scoring", #18). One of `values` is
 * enough: channel keys, source ids, `LeadResponse` values, options of a
 * select field, or `1` and `0` for a yes-or-no field. A number field has
 * `atLeast` instead.
 */
final readonly class ScoringRule
{
    /**
     * @param  string|null  $field  The key of a custom field of deals, for `ScoringRuleKind::Field`
     * @param  list<string>  $values
     * @param  int  $points  Below zero for what makes a lead less promising
     */
    public function __construct(
        public ScoringRuleKind $kind,
        public int $points,
        public ?string $field = null,
        public array $values = [],
        public ?float $atLeast = null,
    ) {}

    /**
     * @return array{kind: string, field: string|null, values: list<string>, at_least: int|float|null, points: int}
     */
    public function toArray(): array
    {
        // A whole number stays one in JSON, so an unchanged rule compares equal.
        $atLeast = $this->atLeast !== null && floor($this->atLeast) === $this->atLeast ? (int) $this->atLeast : $this->atLeast;

        return ['kind' => $this->kind->value, 'field' => $this->field, 'values' => $this->values, 'at_least' => $atLeast, 'points' => $this->points];
    }
}
