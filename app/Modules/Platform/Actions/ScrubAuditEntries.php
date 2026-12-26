<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Data\RecordIds;
use App\Modules\Platform\Enums\ActorType;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The one exception to the append-only audit log (DES-0003 A8, DES-0013):
 * takes names and values out of the entries of records whose personal data was
 * erased. Event, time and staff member stay.
 *
 * It writes past `AuditLog`, which refuses every change. Only erasing
 * personal data may call it, in its transaction. An install whose database
 * user may not update `audit_logs` allows it for exactly these columns:
 * `subject_label`, `diff`, `context`, `ip_address`, `user_agent`.
 */
class ScrubAuditEntries
{
    private const string TABLE = 'audit_logs';

    /**
     * Empties the entries of records that were erased.
     */
    public function erased(RecordIds $records): void
    {
        foreach ($records->chunks() as [$alias, $ids]) {
            $entries = fn () => DB::table(self::TABLE)->where('subject_type', $alias)->whereIn('subject_id', $ids);

            $entries()->where('actor_type', ActorType::Customer->value)->update(['ip_address' => null, 'user_agent' => null]);
            $entries()->update(['subject_label' => null, 'diff' => null, 'context' => null]);
        }
    }

    /**
     * Takes only the customer's address and browser, and the given attributes,
     * out of the entries of documents that stay.
     *
     * @param  list<string>  $attributes
     */
    public function kept(RecordIds $records, array $attributes): void
    {
        foreach ($records->chunks() as [$alias, $ids]) {
            $entries = fn () => DB::table(self::TABLE)->where('subject_type', $alias)->whereIn('subject_id', $ids);

            $entries()->where('actor_type', ActorType::Customer->value)->update(['ip_address' => null, 'user_agent' => null]);

            if ($attributes === []) {
                continue;
            }

            $entries()->whereNotNull('diff')->select(['id', 'diff'])->chunkById(RecordIds::CHUNK, function ($rows) use ($attributes): void {
                foreach ($rows as $row) {
                    $this->takeOut($row, array_flip($attributes));
                }
            });
        }
    }

    /**
     * @param  array<string, int>  $attributes
     */
    private function takeOut(stdClass $row, array $attributes): void
    {
        $diff = json_decode((string) $row->diff, true);

        if (! is_array($diff)) {
            return;
        }

        $scrubbed = array_map(fn (mixed $side): mixed => is_array($side) ? array_diff_key($side, $attributes) : $side, $diff);

        if ($scrubbed !== $diff) {
            DB::table(self::TABLE)->where('id', $row->id)->update(['diff' => json_encode($scrubbed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        }
    }
}
