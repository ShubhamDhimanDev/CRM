<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts the channel rules in the given order (DES-0007 K10: the first match
 * wins). Recorded as one audit entry, `leads.channel_rule.reordered`, with
 * the keys before and after. The caller authorises
 * `leads.channel_rule.update`.
 */
class ReorderChannelRules
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  list<int>  $ids  Every rule's id, once
     *
     * @throws ValidationException keyed `order`
     */
    public function handle(?User $actor, array $ids): void
    {
        DB::transaction(function () use ($actor, $ids): void {
            $rules = ChannelRule::query()->lockForUpdate()->orderBy('position')->orderBy('id')->get();
            $known = $rules->pluck('id')->all();

            if (count($ids) !== count(array_unique($ids)) || array_diff($known, $ids) !== [] || array_diff($ids, $known) !== []) {
                throw ValidationException::withMessages(['order' => __('The order must list every rule once.')]);
            }

            $before = $rules->pluck('key')->all();
            $ordered = $rules->sortBy(fn (ChannelRule $rule): int|false => array_search($rule->id, $ids, true))->values();

            foreach ($ordered as $index => $rule) {
                if ($rule->position !== $index + 1) {
                    ChannelRule::query()->whereKey($rule->id)->update(['position' => $index + 1]);
                }
            }

            $after = $ordered->pluck('key')->all();

            if ($before !== $after) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'leads.channel_rule.reordered',
                    before: ['order' => $before],
                    after: ['order' => $after],
                    actorId: $actor?->id,
                ));
            }
        });
    }
}
