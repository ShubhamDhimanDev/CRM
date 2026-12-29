<?php

namespace App\Modules\Leads\Data\Settings;

use App\Modules\Leads\Queries\ChannelUses;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\GuardsSettingsChanges;
use App\Modules\Platform\Contracts\SettingsGroup;
use Illuminate\Validation\ValidationException;

/**
 * Group `leads.channels` (DES-0007 K10): the marketing channels leads are
 * reported by. Deals store the key, so a label can be renamed; a deal keeps
 * the key of a channel that was removed later.
 */
final class LeadChannelsSettings implements GuardsSettingsChanges, SettingsGroup
{
    use ReadsSettingsValues;

    /**
     * The channel of a lead that no rule matches.
     */
    public const string OTHER = 'other';

    public const int KEY_MAX = 50;

    public const int LABEL_MAX = 50;

    public const int CHANNELS_MAX = 50;

    public const array GROUPS = ['paid', 'organic', 'direct', 'referral', 'other'];

    /**
     * @param  list<array{key: string, label: string, group: string}>  $channels
     */
    public function __construct(public readonly array $channels) {}

    public static function group(): string
    {
        return 'leads.channels';
    }

    public static function defaults(): array
    {
        return ['channels' => self::defaultChannels()];
    }

    public static function rules(): array
    {
        return [
            'channels' => ['required', 'list', 'max:'.self::CHANNELS_MAX],
            'channels.*.key' => ['required', 'string', 'max:'.self::KEY_MAX, 'regex:/^[a-z][a-z0-9_]*$/D', 'distinct'],
            'channels.*.label' => ['required', 'string', 'max:'.self::LABEL_MAX],
            'channels.*.group' => ['required', 'string', 'in:'.implode(',', self::GROUPS)],
        ];
    }

    /**
     * Refuses to remove the channel for everything no rule matches, and one
     * that a rule or a source still uses.
     *
     * @throws ValidationException keyed `channels`
     */
    public static function guardChanges(array $before, array $after): void
    {
        $labels = array_column(self::fromArray($before)->channels, 'label', 'key');
        $kept = array_column(self::fromArray($after)->channels, 'key');

        if (! in_array(self::OTHER, $kept, true)) {
            throw ValidationException::withMessages(['channels' => __('The channel ":channel" has to stay: leads that no rule matches get it.', ['channel' => $labels[self::OTHER] ?? 'Other'])]);
        }

        $removed = array_values(array_diff(array_keys($labels), $kept));

        foreach ($removed === [] ? [] : app(ChannelUses::class)->of($removed) as $channel => $names) {
            throw ValidationException::withMessages(['channels' => __('The channel ":channel" is still used by: :names. Choose another channel there first.', [
                'channel' => $labels[$channel] ?? $channel,
                'names' => implode(', ', $names),
            ])]);
        }
    }

    public static function fromArray(array $values): static
    {
        $channels = [];

        foreach (self::arrayValue($values['channels'] ?? null) as $channel) {
            $channel = self::arrayValue($channel);
            $key = self::stringValue($channel['key'] ?? null, '');

            if ($key !== '') {
                $group = self::stringValue($channel['group'] ?? null, self::OTHER);
                $channels[] = [
                    'key' => $key,
                    'label' => self::stringValue($channel['label'] ?? null, $key),
                    'group' => in_array($group, self::GROUPS, true) ? $group : self::OTHER,
                ];
            }
        }

        return new self($channels === [] ? self::defaultChannels() : $channels);
    }

    public function toArray(): array
    {
        return ['channels' => $this->channels];
    }

    public function has(string $key): bool
    {
        return in_array($key, array_column($this->channels, 'key'), true);
    }

    /**
     * The channel's label, or its key when it was removed.
     */
    public function label(string $key): string
    {
        return array_column($this->channels, 'label', 'key')[$key] ?? $key;
    }

    /**
     * For a select box.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(): array
    {
        return array_map(fn (array $channel): array => ['value' => $channel['key'], 'label' => $channel['label']], $this->channels);
    }

    /**
     * @return list<array{key: string, label: string, group: string}>
     */
    private static function defaultChannels(): array
    {
        return [
            ['key' => 'paid_search', 'label' => 'Paid search', 'group' => 'paid'],
            ['key' => 'paid_social', 'label' => 'Paid social', 'group' => 'paid'],
            ['key' => 'organic_search', 'label' => 'Organic search', 'group' => 'organic'],
            ['key' => 'organic_social', 'label' => 'Organic social', 'group' => 'organic'],
            ['key' => 'email', 'label' => 'Email', 'group' => 'other'],
            ['key' => 'referral', 'label' => 'Referral', 'group' => 'referral'],
            ['key' => 'direct', 'label' => 'Direct', 'group' => 'direct'],
            ['key' => self::OTHER, 'label' => 'Other', 'group' => 'other'],
        ];
    }
}
