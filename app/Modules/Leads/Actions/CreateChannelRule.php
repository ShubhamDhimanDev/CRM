<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Pipelines\Actions\PipelineKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds a channel rule after the others (DES-0007 K10). The key comes from
 * the name and never changes. Audited through `RecordsAudit`. The caller
 * authorises `leads.channel_rule.update`; packs call it with a null actor
 * and their own key.
 */
class CreateChannelRule
{
    public function __construct(
        private readonly PipelineKeys $keys,
        private readonly ChannelRuleRules $rules,
    ) {}

    /**
     * @param  array<array-key, mixed>  $conditions
     *
     * @throws ValidationException keyed `name`, `conditions`, `conditions.<key>`, `channel` or `key`
     */
    public function handle(?User $actor, string $name, array $conditions, string $channel, bool $isActive = true, ?string $key = null): ChannelRule
    {
        $name = $this->rules->name($name);
        $conditions = $this->rules->conditions($conditions);
        $channel = $this->rules->channel($channel);

        return DB::transaction(function () use ($name, $conditions, $channel, $isActive, $key): ChannelRule {
            ChannelRule::query()->lockForUpdate()->get(['id']);

            $rule = new ChannelRule([
                'key' => $this->keys->keyFor($key, $name, fn (string $candidate): bool => ChannelRule::query()->where('key', $candidate)->exists(), 'rule'),
                'name' => $name,
                'position' => (int) ChannelRule::query()->max('position') + 1,
                'conditions' => $conditions,
                'channel' => $channel,
                'is_active' => $isActive,
            ]);
            $rule->save();

            return $rule;
        });
    }
}
