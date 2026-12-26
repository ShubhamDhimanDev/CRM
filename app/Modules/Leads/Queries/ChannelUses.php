<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Leads\Models\LeadSource;

/**
 * What still gives leads a channel or looks at it, so a channel in use is
 * not removed from the list: channel rules, assignment rules and the default
 * channel of a source. Archived ones do not count.
 */
class ChannelUses
{
    /**
     * The names of what uses one of the channels, by channel.
     *
     * @param  list<string>  $channels
     * @return array<string, list<string>>
     */
    public function of(array $channels): array
    {
        $uses = [];

        foreach (ChannelRule::query()->whereIn('channel', $channels)->orderBy('position')->get(['name', 'channel']) as $rule) {
            $uses[$rule->channel][] = $rule->name;
        }

        foreach (AssignmentRule::query()->whereNull('archived_at')->orderBy('position')->get(['name', 'conditions']) as $rule) {
            foreach (array_intersect($channels, $rule->conditions['channels'] ?? []) as $channel) {
                $uses[$channel][] = $rule->name;
            }
        }

        foreach (LeadSource::query()->whereNull('archived_at')->orderBy('name')->get(['name', 'options']) as $source) {
            $channel = $source->options['default_channel'] ?? null;

            if (is_string($channel) && in_array($channel, $channels, true)) {
                $uses[$channel][] = $source->name;
            }
        }

        return $uses;
    }
}
