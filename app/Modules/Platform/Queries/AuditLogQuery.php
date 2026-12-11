<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Models\AuditLog;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Pagination\Cursor;

/**
 * Reads the audit log for the viewer and record history (DES-0003 "Viewer").
 *
 * Newest first with cursor pagination on `id`, so every filter rides an index
 * that ends with `id` (DES-0003 index map). Authorization
 * (`platform.audit.view`) is the caller's job.
 */
class AuditLogQuery
{
    /**
     * @param  int|null  $actorId  Only entries made by this user
     * @param  string|null  $subjectType  Only entries about this record type (morph alias, for example `pipelines.deal`)
     * @param  int|null  $subjectId  With `$subjectType`: the history of one record
     * @param  string|null  $event  Only this event, for example `pipelines.deal.won`
     * @param  DateTimeInterface|null  $from  Entries at or after this moment
     * @param  DateTimeInterface|null  $until  Entries at or before this moment
     * @param  Cursor|string|null  $cursor  The page to read; null reads the `cursor` request parameter
     * @return CursorPaginator<int, AuditLog>
     */
    public function paginate(
        ?int $actorId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?string $event = null,
        ?DateTimeInterface $from = null,
        ?DateTimeInterface $until = null,
        int $perPage = 50,
        Cursor|string|null $cursor = null,
    ): CursorPaginator {
        return AuditLog::query()
            ->when($actorId !== null, fn ($query) => $query->where('actor_id', $actorId))
            ->when($subjectType !== null, fn ($query) => $query->where('subject_type', $subjectType))
            ->when($subjectType !== null && $subjectId !== null, fn ($query) => $query->where('subject_id', $subjectId))
            ->when($event !== null, fn ($query) => $query->where('event', $event))
            ->when($from !== null, fn ($query) => $query->where('occurred_at', '>=', $this->asStored($from)))
            ->when($until !== null, fn ($query) => $query->where('occurred_at', '<=', $this->asStored($until)))
            ->orderByDesc('id')
            ->cursorPaginate($perPage, cursor: $cursor);
    }

    /**
     * The moment in the stored format: UTC with milliseconds, so string
     * comparison on SQLite matches MySQL's datetime(3) comparison.
     */
    private function asStored(?DateTimeInterface $moment): ?string
    {
        return $moment === null ? null : CarbonImmutable::instance($moment)->utc()->format('Y-m-d H:i:s.v');
    }
}
