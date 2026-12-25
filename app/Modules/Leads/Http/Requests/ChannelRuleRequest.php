<?php

namespace App\Modules\Leads\Http\Requests;

use App\Modules\Leads\Actions\ChannelRuleRules;
use App\Modules\Leads\Http\Requests\Concerns\ReadsTextLists;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The channel rule form. `ChannelRuleRules` checks the conditions; the route
 * authorises `leads.channel_rule.update`.
 */
class ChannelRuleRequest extends FormRequest
{
    use ReadsTextLists;

    /** Conditions typed as text. */
    private const array TEXT_LISTS = ['utm_medium', 'utm_source', 'referrer_domains'];

    /** Conditions chosen from a list. */
    private const array CHECKLISTS = ['click_ids', 'source_types'];

    private const array FLAGS = ['has_referrer', 'has_utm'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.ChannelRuleRules::NAME_MAX],
            'channel' => ['required', 'string'],
            'is_active' => ['required', 'boolean'],
            'conditions' => ['present', 'array:'.implode(',', [...self::TEXT_LISTS, ...self::CHECKLISTS, ...self::FLAGS])],
            ...array_fill_keys(array_map(fn (string $key): string => "conditions.{$key}", self::TEXT_LISTS), ['nullable', 'string', 'max:30000']),
            ...array_fill_keys(array_map(fn (string $key): string => "conditions.{$key}", self::CHECKLISTS), ['nullable', 'array', 'list']),
            ...array_fill_keys(array_map(fn (string $key): string => "conditions.{$key}.*", self::CHECKLISTS), ['string']),
            ...array_fill_keys(array_map(fn (string $key): string => "conditions.{$key}", self::FLAGS), ['nullable', 'boolean']),
        ];
    }

    /**
     * Only the conditions that are set.
     *
     * @return array<string, list<string>|bool>
     */
    public function conditions(): array
    {
        $conditions = [];

        foreach (self::TEXT_LISTS as $key) {
            $conditions[$key] = $this->textList("conditions.{$key}");
        }

        foreach (self::CHECKLISTS as $key) {
            $conditions[$key] = array_values(array_filter((array) $this->input("conditions.{$key}"), is_string(...)));
        }

        $conditions = array_filter($conditions, fn (array $values): bool => $values !== []);

        foreach (self::FLAGS as $key) {
            if ($this->input("conditions.{$key}") !== null) {
                $conditions[$key] = $this->boolean("conditions.{$key}");
            }
        }

        return $conditions;
    }
}
