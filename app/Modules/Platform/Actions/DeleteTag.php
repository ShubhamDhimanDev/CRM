<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Tag;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a tag of the shared vocabulary and detaches it from every record
 * (DES-0005 "Tags"). The pivot rows are deleted in chunks by `id` before
 * the tag row, so one statement never removes millions of rows; the
 * foreign key's `cascadeOnDelete` is only a safety net. The chunks page by
 * `id` and read with a lock: on MySQL a plain read could keep returning
 * rows another request has already removed. One audit entry
 * `platform.tag.deleted` records the tag and how many records lost it. The
 * caller authorises `platform.tag.update`.
 */
class DeleteTag
{
    /**
     * Pivot rows deleted per statement.
     */
    public const int CHUNK = 1000;

    public function __construct(private readonly RecordAudit $recordAudit) {}

    /**
     * @param  User|null  $actor  The user making the change; null for system work
     */
    public function handle(?User $actor, Tag $tag): void
    {
        DB::transaction(function () use ($actor, $tag): void {
            $tag = Tag::query()->lockForUpdate()->findOrFail($tag->id);
            $detached = 0;

            DB::table(Tag::PIVOT_TABLE)->select('id')->where('tag_id', $tag->id)->lockForUpdate()->chunkById(self::CHUNK, function (Collection $rows) use (&$detached): void {
                $detached += DB::table(Tag::PIVOT_TABLE)->whereIn('id', $rows->pluck('id'))->delete();
            });

            $tag->delete();

            $this->recordAudit->handle(new AuditEntry(
                event: 'platform.tag.deleted',
                subject: $tag,
                before: ['name' => $tag->name, 'colour' => $tag->colour],
                context: ['records_untagged' => $detached],
                actorId: $actor?->id,
            ));
        });
    }
}
