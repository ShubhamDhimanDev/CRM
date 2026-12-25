<?php

namespace App\Modules\Activities\Queries;

use App\Models\User;
use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Policies\ActivityPolicy;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Cursor;
use InvalidArgumentException;

/**
 * A record's timeline, newest first, 50 entries a page with a cursor
 * (DES-0007 "Timeline and tasks", K7): a deal's entries by context, a
 * contact's by contact. Deleted notes and call logs are left out. The
 * caller checks that the user may view the record.
 */
class Timeline
{
    public const int PER_PAGE = 50;

    public function __construct(
        private readonly TimelineTargetRegistry $targets,
        private readonly TimelineEntryTypeRegistry $types,
        private readonly ActivityPolicy $policy,
    ) {}

    /**
     * @return CursorPaginator<int, Activity>
     *
     * @throws InvalidArgumentException for a record that has no timeline
     */
    private function entries(Model $record, ?string $cursor = null): CursorPaginator
    {
        $target = $this->targets->forRecord($record)
            ?? throw new InvalidArgumentException('The record ['.$record->getMorphClass().'] has no timeline.');

        $query = Activity::query()->with('actor:id,name');

        if ($target->listsByContact) {
            $query->where('contact_id', $record->getKey());
        } else {
            $query->where('context_type', $record->getMorphClass())->where('context_id', $record->getKey());
        }

        return $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE, ['*'], 'cursor', $cursor);
    }

    /**
     * One page of the timeline as the frontend shows it.
     *
     * @return array{data: list<array{id: int, type: string, label: string, icon: string, component: string|null, summary: string, body: string|null, properties: array<string, mixed>, occurredAt: string, actor: array{id: int, name: string}|null, canEdit: bool, canDelete: bool}>, next_cursor: string|null}
     */
    public function page(User $user, Model $record, ?string $cursor = null): array
    {
        $entries = $this->entries($record, $cursor);

        return [
            'data' => array_values(array_map(fn (Activity $entry): array => $this->present($user, $entry), $entries->items())),
            'next_cursor' => $this->nextCursor($entries),
        ];
    }

    /**
     * The newest entries about one record that has no timeline of its own,
     * such as an invoice on its deal's timeline. The caller authorises
     * viewing the record.
     *
     * @return list<array{id: int, type: string, label: string, icon: string, component: string|null, summary: string, body: string|null, properties: array<string, mixed>, occurredAt: string, actor: array{id: int, name: string}|null, canEdit: bool, canDelete: bool}>
     */
    public function about(User $user, Model $subject): array
    {
        $entries = Activity::query()
            ->with('actor:id,name')
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->orderByDesc('id')
            ->limit(self::PER_PAGE)
            ->get();

        return array_values($entries->map(fn (Activity $entry): array => $this->present($user, $entry))->all());
    }

    /**
     * The next page's cursor with the time as stored: the paginator's own
     * drops the milliseconds, and would skip entries of the same second.
     *
     * @param  CursorPaginator<int, Activity>  $entries
     */
    private function nextCursor(CursorPaginator $entries): ?string
    {
        $last = collect($entries->items())->last();

        if ($last === null || ! $entries->hasMorePages()) {
            return null;
        }

        return (new Cursor(['occurred_at' => $last->getRawOriginal('occurred_at'), 'id' => $last->id]))->encode();
    }

    /**
     * @return array{id: int, type: string, label: string, icon: string, component: string|null, summary: string, body: string|null, properties: array<string, mixed>, occurredAt: string, actor: array{id: int, name: string}|null, canEdit: bool, canDelete: bool}
     */
    private function present(User $user, Activity $entry): array
    {
        $type = $this->types->find($entry->type);
        $mayChange = ($type->isManual ?? false) && $this->policy->mayChange($user, $entry);

        return [
            'id' => $entry->id,
            'type' => $entry->type,
            'label' => $type->label ?? $entry->type,
            'icon' => $type->icon ?? 'history',
            'component' => $type?->component,
            'summary' => $entry->summary,
            'body' => $entry->body,
            'properties' => $entry->properties ?? [],
            'occurredAt' => $entry->occurred_at->toIso8601String(),
            'actor' => $entry->actor ? ['id' => $entry->actor->id, 'name' => $entry->actor->name] : null,
            'canEdit' => $mayChange && $entry->type === ManualEntryRules::NOTE,
            'canDelete' => $mayChange,
        ];
    }
}
