<?php

namespace App\Modules\Leads\Data\Settings;

use App\Modules\Leads\Data\ScoreBand;
use App\Modules\Leads\Data\ScoringRule;
use App\Modules\Leads\Enums\ScoringRuleKind;
use App\Modules\Leads\Queries\ScoringChoices;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\GuardsSettingsChanges;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\JsonContent;
use Illuminate\Validation\ValidationException;

/**
 * Group `leads.scoring` (DES-0021 "Scoring", #18, #25): the bands a score
 * falls into and the rules that give points. The points of every rule that
 * fits are added up; the score stays between 0 and 100.
 */
final class LeadScoringSettings implements GuardsSettingsChanges, SettingsGroup
{
    use ReadsSettingsValues;

    public const int SCORE_MAX = 100;

    public const int BANDS_MAX = 10;

    public const int RULES_MAX = 50;

    public const int KEY_MAX = 50;

    public const int LABEL_MAX = 50;

    /**
     * @param  non-empty-list<ScoreBand>  $bands  Highest first; the last one starts at 0
     * @param  list<ScoringRule>  $rules
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly array $bands,
        public readonly array $rules,
    ) {}

    public static function group(): string
    {
        return 'leads.scoring';
    }

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'bands' => [
                ['key' => 'hot', 'label' => 'Hot', 'min_score' => 60, 'alerts_managers' => true],
                ['key' => 'warm', 'label' => 'Warm', 'min_score' => 30, 'alerts_managers' => false],
                ['key' => 'cold', 'label' => 'Cold', 'min_score' => 0, 'alerts_managers' => false],
            ],
            'rules' => [
                ['kind' => 'channel', 'field' => null, 'values' => ['referral'], 'at_least' => null, 'points' => 30],
                ['kind' => 'channel', 'field' => null, 'values' => ['paid_search'], 'at_least' => null, 'points' => 20],
                ['kind' => 'response', 'field' => null, 'values' => ['email', 'enquiry'], 'at_least' => null, 'points' => 30],
                ['kind' => 'response', 'field' => null, 'values' => ['call'], 'at_least' => null, 'points' => 20],
            ],
        ];
    }

    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'bands' => ['required', 'list', 'max:'.self::BANDS_MAX],
            'bands.*.key' => ['required', 'string', 'max:'.self::KEY_MAX, 'regex:/^[a-z][a-z0-9_]*$/D', 'distinct'],
            'bands.*.label' => ['required', 'string', 'max:'.self::LABEL_MAX],
            'bands.*.min_score' => ['required', 'integer', 'between:0,'.self::SCORE_MAX, 'distinct'],
            'bands.*.alerts_managers' => ['required', 'boolean'],
            'rules' => ['present', 'list', 'max:'.self::RULES_MAX],
            'rules.*.kind' => ['required', 'string', 'in:'.implode(',', array_column(ScoringRuleKind::cases(), 'value'))],
            'rules.*.field' => ['nullable', 'string', 'max:64'],
            'rules.*.values' => ['present', 'list', 'max:100'],
            'rules.*.values.*' => ['string', 'max:64'],
            'rules.*.at_least' => ['nullable', 'numeric', 'between:-1000000000,1000000000'],
            'rules.*.points' => ['required', 'integer', 'between:-'.self::SCORE_MAX.','.self::SCORE_MAX],
        ];
    }

    /**
     * Refuses bands without one that starts at 0, and a new or changed rule
     * that names something that is not there. A rule that was fine when it was
     * saved stays, so the page can be saved after a field was archived.
     *
     * @throws ValidationException keyed `bands` or `rules.<index>`
     */
    public static function guardChanges(array $before, array $after): void
    {
        $settings = self::fromArray($after);

        if ($settings->bands[array_key_last($settings->bands)]->minScore !== 0) {
            throw ValidationException::withMessages(['bands' => __('One band has to start at 0, so that every lead has a band.')]);
        }

        $known = array_map(fn (ScoringRule $rule): array => $rule->toArray(), self::fromArray($before)->rules);
        $errors = [];

        foreach ($settings->rules as $index => $rule) {
            if (array_any($known, fn (array $saved): bool => JsonContent::same([...$saved, 'points' => 0], [...$rule->toArray(), 'points' => 0]))) {
                continue;
            }

            $problem = app(ScoringChoices::class)->problemWith($rule);

            if ($problem !== null) {
                $errors["rules.{$index}"] = $problem;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $bands = self::bands(self::arrayValue($values['bands']));

        return new self(
            self::boolValue($values['enabled'], true),
            $bands === [] ? [new ScoreBand('cold', 'Cold', 0, false)] : $bands,
            self::scoringRules(self::arrayValue($values['rules'])),
        );
    }

    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'bands' => array_map(fn (ScoreBand $band): array => $band->toArray(), $this->bands),
            'rules' => array_map(fn (ScoringRule $rule): array => $rule->toArray(), $this->rules),
        ];
    }

    public function bandFor(int $score): ScoreBand
    {
        return array_find($this->bands, fn (ScoreBand $band): bool => $score >= $band->minScore) ?? $this->bands[array_key_last($this->bands)];
    }

    public function band(string $key): ?ScoreBand
    {
        return array_find($this->bands, fn (ScoreBand $band): bool => $band->key === $key);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<ScoreBand>
     */
    private static function bands(array $values): array
    {
        $bands = [];

        foreach ($values as $band) {
            $band = self::arrayValue($band);
            $key = self::stringValue($band['key'] ?? null, '');

            if ($key !== '') {
                $bands[] = new ScoreBand(
                    $key,
                    self::stringValue($band['label'] ?? null, $key),
                    self::intValue($band['min_score'] ?? null, 0),
                    self::boolValue($band['alerts_managers'] ?? null, false),
                );
            }
        }

        usort($bands, fn (ScoreBand $a, ScoreBand $b): int => $b->minScore <=> $a->minScore);

        return $bands;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<ScoringRule>
     */
    private static function scoringRules(array $values): array
    {
        $rules = [];

        foreach ($values as $rule) {
            $rule = self::arrayValue($rule);
            $kind = ScoringRuleKind::tryFrom(self::stringValue($rule['kind'] ?? null, ''));

            if ($kind !== null) {
                $atLeast = $kind === ScoringRuleKind::Field ? $rule['at_least'] ?? null : null;
                $points = $rule['points'] ?? null;

                $rules[] = new ScoringRule(
                    kind: $kind,
                    points: is_numeric($points) ? max(-self::SCORE_MAX, min(self::SCORE_MAX, (int) $points)) : 0,
                    field: $kind === ScoringRuleKind::Field ? self::nullableString($rule['field'] ?? null) : null,
                    values: is_numeric($atLeast) ? [] : self::stringList($rule['values'] ?? null),
                    atLeast: is_numeric($atLeast) ? (float) $atLeast : null,
                );
            }
        }

        return $rules;
    }
}
