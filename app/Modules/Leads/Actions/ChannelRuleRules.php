<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\ChannelConditions;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Validation\ValidationException;

/**
 * What the channel-rule Actions check (DES-0007 K10).
 */
class ChannelRuleRules
{
    public const int NAME_MAX = 100;

    public const int VALUES_MAX = 100;

    public const int VALUE_LENGTH_MAX = 255;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @throws ValidationException keyed `name`
     */
    public function name(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('Enter a name of at most :max characters.', ['max' => self::NAME_MAX])]);
        }

        return $name;
    }

    /**
     * @throws ValidationException keyed `channel`
     */
    public function channel(string $channel): string
    {
        if (! $this->settings->get(LeadChannelsSettings::class)->has($channel)) {
            throw ValidationException::withMessages(['channel' => __('Choose a channel from the list.')]);
        }

        return $channel;
    }

    /**
     * The conditions as they are stored: lower-case, without repeats, only
     * those that are set. A rule needs at least one, because one that
     * matches everything would hide all rules after it.
     *
     * @param  array<array-key, mixed>  $conditions
     * @return array<string, list<string>|bool>
     *
     * @throws ValidationException keyed `conditions` or `conditions.<key>`
     */
    public function conditions(array $conditions): array
    {
        $unknown = array_diff(array_keys($conditions), ChannelConditions::LISTS, ChannelConditions::FLAGS);

        if ($unknown !== []) {
            throw ValidationException::withMessages(['conditions' => __('The condition [:key] does not exist.', ['key' => reset($unknown)])]);
        }

        $stored = ChannelConditions::fromArray($conditions)->toArray();

        if ($stored === []) {
            throw ValidationException::withMessages(['conditions' => __('Set at least one condition.')]);
        }

        foreach ($stored as $key => $values) {
            if (! is_array($values)) {
                continue;
            }

            if (count($values) > self::VALUES_MAX || array_any($values, fn (string $value): bool => mb_strlen($value) > self::VALUE_LENGTH_MAX)) {
                throw ValidationException::withMessages(["conditions.{$key}" => __('Enter at most :max values of at most :length characters.', ['max' => self::VALUES_MAX, 'length' => self::VALUE_LENGTH_MAX])]);
            }

            if ($key === 'source_types' && array_diff($values, array_column(SourceType::cases(), 'value')) !== []) {
                throw ValidationException::withMessages(["conditions.{$key}" => __('Choose source types from the list.')]);
            }

            if ($key === 'referrer_domains' && array_any($values, fn (string $value): bool => preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)*(?:\.[a-z]{2,}|\.\*)$/D', $value) !== 1)) {
                throw ValidationException::withMessages(["conditions.{$key}" => __('Enter domains such as example.com, without https:// or a path.')]);
            }
        }

        return $stored;
    }
}
