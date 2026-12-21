<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Tag;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Merges one tag into another (DES-0005 "Tags"): every record tagged with
 * the source ends up tagged with the target, and the source tag is
 * deleted.
 *
 * The pivot is changed in chunks by `id`, so one statement never touches
 * millions of rows: rows whose record already has the target are deleted
 * (re-pointing them would break the unique index), the rest are re-pointed.
 * The chunks page by `id` and read with a lock: on MySQL a plain read could
 * keep returning rows another request has already removed.
 * One audit entry `platform.tag.merged` on the target records the source
 * and the row counts. The caller authorises `platform.tag.update`.
 */
class MergeTags
{
    /**
     * Pivot rows changed per statement.
     */
    public const int CHUNK = 1000;

    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     * @return Tag The target tag
     *
     * @throws ValidationException keyed `target` when both are the same tag
     */
    public function handle(?User $actor, Tag $source, Tag $target): Tag
    {
        if ($source->is($target)) {
            throw ValidationException::withMessages([
                'target' => __('A tag cannot be merged into itself.'),
            ]);
        }

        return DB::transaction(function () use ($actor, $source, $target): Tag {
            $locked = Tag::query()->whereKey([$source->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked->get($source->id) ?? Tag::query()->findOrFail($source->id);
            $target = $locked->get($target->id) ?? Tag::query()->findOrFail($target->id);

            $duplicates = 0;

            $this->duplicateRows($source, $target)->chunkById(self::CHUNK, function (Collection $rows) use (&$duplicates): void {
                $duplicates += DB::table(Tag::PIVOT_TABLE)->whereIn('id', $rows->pluck('id'))->delete();
            }, 'src.id', 'id');

            $moved = 0;

            DB::table(Tag::PIVOT_TABLE)->select('id')->where('tag_id', $source->id)->lockForUpdate()->chunkById(self::CHUNK, function (Collection $rows) use ($target, &$moved): void {
                $moved += DB::table(Tag::PIVOT_TABLE)->whereIn('id', $rows->pluck('id'))->update(['tag_id' => $target->id]);
            });

            $source->delete();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.tag.merged',
                subject: $target,
                context: [
                    'source' => ['id' => $source->id, 'name' => $source->name, 'colour' => $source->colour],
                    'records_moved' => $moved,
                    'records_already_tagged' => $duplicates,
                ],
                actorId: $actor?->id,
            ));

            return $target;
        });
    }

    /**
     * The source's pivot rows whose record already has the target. A join,
     * not `EXISTS`: MySQL does not apply the lock to a subquery's rows.
     */
    private function duplicateRows(Tag $source, Tag $target): Builder
    {
        return DB::table(Tag::PIVOT_TABLE.' as src')
            ->select('src.id')
            ->join(Tag::PIVOT_TABLE.' as tgt', function (JoinClause $join) use ($target): void {
                $join->on('tgt.taggable_type', '=', 'src.taggable_type')
                    ->on('tgt.taggable_id', '=', 'src.taggable_id')
                    ->where('tgt.tag_id', '=', $target->id);
            })
            ->where('src.tag_id', $source->id)
            ->lockForUpdate();
    }
}
