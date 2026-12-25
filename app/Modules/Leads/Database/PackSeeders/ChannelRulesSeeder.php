<?php

namespace App\Modules\Leads\Database\PackSeeders;

use App\Modules\Leads\Actions\ChannelRuleRules;
use App\Modules\Leads\Actions\CreateChannelRule;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Pipelines\Actions\PipelineKeys;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\SeededRecord;

/**
 * The `channel_rules` pack section (DES-0007 "Pack sections", K10): record
 * key = rule key, in the order of the file. An existing rule with the key is
 * adopted as it is, and a rule whose channel the install removed waits.
 */
class ChannelRulesSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly CreateChannelRule $createChannelRule,
        private readonly Settings $settings,
    ) {}

    public static function section(): string
    {
        return 'channel_rules';
    }

    public static function module(): string
    {
        return LeadsModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['max:'.PipelineKeys::MAX_LENGTH, 'regex:'.PipelineKeys::PATTERN],
            'name' => ['required', 'string', 'max:'.ChannelRuleRules::NAME_MAX],
            'conditions' => ['required', 'array'],
            'channel' => ['required', 'string', 'max:'.LeadChannelsSettings::KEY_MAX],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        $channel = (string) $item['channel'];

        return $this->settings->get(LeadChannelsSettings::class)->has($channel) ? null : "the channel [{$channel}] is not in the channel list";
    }

    public function find(array $item): ?SeededRecord
    {
        $rule = ChannelRule::query()->where('key', $item['key'])->first();

        return $rule === null ? null : SeededRecord::of($rule);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        return SeededRecord::of($this->createChannelRule->handle(
            null,
            (string) $item['name'],
            (array) $item['conditions'],
            (string) $item['channel'],
            key: (string) $item['key'],
        ));
    }
}
