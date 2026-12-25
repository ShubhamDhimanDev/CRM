<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\ChannelRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a channel rule (DES-0007 K10); deals keep the channel they have.
 * Audited through `RecordsAudit`. The caller authorises
 * `leads.channel_rule.update`.
 */
class UpdateChannelRule
{
    public function __construct(private readonly ChannelRuleRules $rules) {}

    /**
     * @param  array<array-key, mixed>  $conditions
     *
     * @throws ValidationException keyed `name`, `conditions`, `conditions.<key>` or `channel`
     */
    public function handle(?User $actor, ChannelRule $rule, string $name, array $conditions, string $channel, bool $isActive): ChannelRule
    {
        $name = $this->rules->name($name);
        $conditions = $this->rules->conditions($conditions);

        return DB::transaction(function () use ($rule, $name, $conditions, $channel, $isActive): ChannelRule {
            $rule = ChannelRule::query()->lockForUpdate()->findOrFail($rule->id);
            $rule->fill([
                'name' => $name,
                'conditions' => $conditions,
                'channel' => $channel === $rule->channel ? $channel : $this->rules->channel($channel),
                'is_active' => $isActive,
            ])->save();

            return $rule;
        });
    }
}
