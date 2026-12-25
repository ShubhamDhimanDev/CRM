<?php

namespace App\Modules\Leads\Actions;

use App\Models\User;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts the assignment rules in the given order (DES-0007 "Assignment": the
 * first match wins), archived ones after them. Recorded as one audit entry,
 * `leads.assignment_rule.reordered`, with the keys before and after. The
 * caller authorises `leads.assignment_rule.update`.
 */
class ReorderAssignmentRules
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  list<int>  $ids  The id of every rule that is not archived, once
     *
     * @throws ValidationException keyed `order`
     */
    public function handle(?User $actor, array $ids): void
    {
        DB::transaction(function () use ($actor, $ids): void {
            $rules = AssignmentRule::query()->lockForUpdate()->orderBy('position')->orderBy('id')->get();
            $current = $rules->filter(fn (AssignmentRule $rule): bool => $rule->archived_at === null);
            $known = $current->pluck('id')->all();

            if (count($ids) !== count(array_unique($ids)) || array_diff($known, $ids) !== [] || array_diff($ids, $known) !== []) {
                throw ValidationException::withMessages(['order' => __('The order must list every rule once.')]);
            }

            $before = $current->pluck('key')->values()->all();
            $current = $current->sortBy(fn (AssignmentRule $rule): int|false => array_search($rule->id, $ids, true))->values();
            $after = $current->pluck('key')->all();
            $position = 0;

            foreach ([...$current->all(), ...$rules->filter(fn (AssignmentRule $rule): bool => $rule->archived_at !== null)->all()] as $rule) {
                $position++;

                if ($rule->position !== $position) {
                    AssignmentRule::query()->whereKey($rule->id)->update(['position' => $position]);
                }
            }

            if ($before !== $after) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'leads.assignment_rule.reordered',
                    before: ['order' => $before],
                    after: ['order' => $after],
                    actorId: $actor?->id,
                ));
            }
        });
    }
}
