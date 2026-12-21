<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\HasTags;
use App\Modules\Platform\Contracts\Concerns\TagValidationRules;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Models\Tag;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Tags and untags one record (DES-0005 "Tags"): `handle()` replaces the
 * record's tags with the given names, `attach()` adds them and `detach()`
 * removes them.
 *
 * Names are tidied (trimmed, single spaces) and matched by their
 * lower-cased form, so `VIP`, ` vip ` and `Vip` are one tag. Missing tags
 * are created in the shared vocabulary with the spelling given, each
 * audited as `platform.tag.created`. A change records one audit entry
 * `<entity>.tags_changed` with the record's tag names before and after and
 * the names added and removed; a call that changes nothing records nothing.
 *
 * The record row is locked before its tags are read, so two saves on one
 * record run one after the other; the tags involved are locked before the
 * pivot is written, so none of them is merged or deleted meanwhile. A tag
 * that is already gone is reported under `tags`. A caller with its own
 * transaction locks the record before reading anything else, or its MySQL
 * snapshot may show older tags.
 *
 * The caller authorises the record type's update permission on the record
 * (`RecordType::$updatePermission`); creating a tag while tagging needs no
 * other permission.
 */
class SyncRecordTags
{
    use TagValidationRules;

    public const string AUDIT_VERB = 'tags_changed';

    /**
     * The most tag names one call takes.
     */
    public const int MAX_NAMES = 50;

    /**
     * The SQLSTATE of a unique or foreign key violation, on MySQL and SQLite.
     */
    private const string INTEGRITY_VIOLATION = '23000';

    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly RecordTypeRegistry $recordTypes,
    ) {}

    /**
     * Replaces the record's tags with the given names.
     *
     * @param  Model  $record  A saved record whose model uses `HasTags`
     * @param  list<string>  $names
     * @param  User|null  $actor  The user making the change; null for system work such as an import job without a user
     * @return array{added: list<string>, removed: list<string>} Tag names added and removed
     *
     * @throws ValidationException keyed `tags`
     * @throws LogicException when the record cannot be tagged
     */
    public function handle(Model $record, array $names, ?User $actor = null): array
    {
        return $this->apply($record, $names, $actor, fn (array $current, array $given): array => $given);
    }

    /**
     * Adds the given tags to the record; its other tags stay.
     *
     * @param  list<string>  $names
     * @return array{added: list<string>, removed: list<string>}
     *
     * @throws ValidationException keyed `tags`
     * @throws LogicException when the record cannot be tagged
     */
    public function attach(Model $record, array $names, ?User $actor = null): array
    {
        return $this->apply($record, $names, $actor, fn (array $current, array $given): array => $current + $given);
    }

    /**
     * Removes the given tags from the record; names it does not carry are ignored.
     *
     * @param  list<string>  $names
     * @return array{added: list<string>, removed: list<string>}
     *
     * @throws ValidationException keyed `tags`
     * @throws LogicException when the record cannot be tagged
     */
    public function detach(Model $record, array $names, ?User $actor = null): array
    {
        return $this->apply($record, $names, $actor, fn (array $current, array $given): array => array_diff_key($current, $given));
    }

    /**
     * @param  list<string>  $names
     * @param  callable(array<array-key, string>, array<array-key, string>): array<array-key, string>  $desired  The wanted names keyed by normalised name, from the current and the given ones (PHP turns a key such as `2026` into an integer)
     * @return array{added: list<string>, removed: list<string>}
     */
    private function apply(Model $record, array $names, ?User $actor, callable $desired): array
    {
        $this->ensureTaggable($record);

        $given = $this->validated($names);

        return DB::transaction(function () use ($record, $given, $actor, $desired): array {
            $this->lockRecord($record);

            $currentTags = $this->currentTags($record);
            $current = $currentTags->mapWithKeys(fn (Tag $tag): array => [$tag->normalized_name => $tag->name])->all();

            $wanted = $desired($current, $given);
            $addedNames = array_diff_key($wanted, $current);
            $removed = $currentTags->filter(fn (Tag $tag): bool => ! array_key_exists($tag->normalized_name, $wanted));

            if ($addedNames === [] && $removed->isEmpty()) {
                return ['added' => [], 'removed' => []];
            }

            $existing = Tag::query()->whereIn('normalized_name', array_map(strval(...), array_keys($addedNames)))->get();
            $this->lockTags([...$currentTags->modelKeys(), ...$existing->modelKeys()]);

            $added = $this->withMissingCreated($addedNames, $existing->keyBy('normalized_name'), $actor);

            if ($removed->isNotEmpty()) {
                $this->pivotRows($record)->whereIn('tag_id', $removed->modelKeys())->delete();
            }

            if ($added !== []) {
                $this->attachRows($record, $added);
            }

            $before = array_values($current);
            $after = [
                ...array_values(array_diff_key($current, $removed->keyBy('normalized_name')->all())),
                ...array_map(fn (Tag $tag): string => $tag->name, $added),
            ];
            sort($before, SORT_NATURAL | SORT_FLAG_CASE);
            sort($after, SORT_NATURAL | SORT_FLAG_CASE);

            $changes = [
                'added' => array_map(fn (Tag $tag): string => $tag->name, $added),
                'removed' => array_values($removed->map(fn (Tag $tag): string => $tag->name)->all()),
            ];

            $this->recordAudit->handle(new AuditEntry(
                event: $record->getMorphClass().'.'.self::AUDIT_VERB,
                subject: $record,
                before: ['tags' => $before],
                after: ['tags' => $after],
                context: $changes,
                actorId: $actor?->id,
            ));

            $record->unsetRelation('tags');

            return $changes;
        });
    }

    /**
     * @throws ModelNotFoundException when the record has been deleted meanwhile
     */
    private function lockRecord(Model $record): void
    {
        $record->newQueryWithoutScopes()->lockForUpdate()->findOrFail($record->getKey(), [$record->getKeyName()]);
    }

    /**
     * Keeps the tags from being merged or deleted until the transaction ends.
     *
     * @param  list<int|string>  $ids
     *
     * @throws ValidationException when one of them is already gone
     */
    private function lockTags(array $ids): void
    {
        if ($ids !== [] && Tag::query()->whereKey($ids)->sharedLock()->count() !== count($ids)) {
            throw $this->changedByOthers();
        }
    }

    /**
     * The record's tags, read fresh from the database.
     *
     * @return Collection<int, Tag>
     */
    private function currentTags(Model $record): Collection
    {
        return Tag::query()
            ->select('tags.*')
            ->join(Tag::PIVOT_TABLE, Tag::PIVOT_TABLE.'.tag_id', '=', 'tags.id')
            ->where(Tag::PIVOT_TABLE.'.taggable_type', $record->getMorphClass())
            ->where(Tag::PIVOT_TABLE.'.taggable_id', $record->getKey())
            ->orderBy('tags.id')
            ->get();
    }

    /**
     * The record's rows in the tag pivot.
     */
    private function pivotRows(Model $record): Builder
    {
        return DB::table(Tag::PIVOT_TABLE)
            ->where('taggable_type', $record->getMorphClass())
            ->where('taggable_id', $record->getKey());
    }

    /**
     * @throws LogicException
     */
    private function ensureTaggable(Model $record): void
    {
        if (! in_array(HasTags::class, class_uses_recursive($record), true)) {
            throw new LogicException('['.$record::class.'] does not use '.HasTags::class.'.');
        }

        if (! $record->exists) {
            throw new LogicException('Save the record before its tags.');
        }

        if (! $this->recordTypes->supportsTags($record->getMorphClass())) {
            throw new LogicException("Record type [{$record->getMorphClass()}] is not registered for tags.");
        }
    }

    /**
     * The given names tidied, de-duplicated by normalised name (the first
     * spelling wins) and keyed by it.
     *
     * @param  array<array-key, mixed>  $names
     * @return array<array-key, string>
     *
     * @throws ValidationException
     */
    private function validated(array $names): array
    {
        $tidied = array_map(fn (mixed $name): mixed => is_string($name) ? Tag::tidy($name) : $name, $names);

        Validator::make(['tags' => $tidied], [
            'tags' => ['present', 'array', 'list', 'max:'.self::MAX_NAMES],
            'tags.*' => $this->tagNameRules(),
        ], [], ['tags.*' => __('tag')])->validate();

        $given = [];

        foreach ($tidied as $name) {
            /** @var string $name */
            $given[Tag::normalize($name)] ??= $name;
        }

        return $given;
    }

    /**
     * The tags of the given names, creating missing ones (a concurrent
     * creation of the same name is found instead).
     *
     * @param  array<array-key, string>  $names  Keyed by normalised name
     * @param  Collection<array-key, Tag>  $existing  The tags found, keyed by normalised name
     * @return list<Tag>
     *
     * @throws ValidationException when a concurrent creation is not visible to this transaction yet
     */
    private function withMissingCreated(array $names, Collection $existing, ?User $actor): array
    {
        $tags = [];

        foreach ($names as $normalized => $name) {
            try {
                $tag = $existing->get($normalized) ?? Tag::query()->createOrFirst(
                    ['normalized_name' => (string) $normalized],
                    ['name' => $name, 'created_by' => $actor?->id],
                );
            } catch (UniqueConstraintViolationException) {
                throw $this->changedByOthers();
            }

            if ($tag->wasRecentlyCreated) {
                $this->recordAudit->handle(new AuditEntry(
                    event: 'platform.tag.created',
                    subject: $tag,
                    after: ['name' => $tag->name],
                    actorId: $actor?->id,
                ));
            }

            $tags[] = $tag;
        }

        return $tags;
    }

    /**
     * A concurrent save that attached the same tag first hits the unique
     * (`tag_id`, `taggable_type`, `taggable_id`) index, and a tag deleted
     * since it was found hits the foreign key; both are reported under
     * `tags` instead of a server error.
     *
     * @param  list<Tag>  $tags
     *
     * @throws ValidationException
     */
    private function attachRows(Model $record, array $tags): void
    {
        $now = CarbonImmutable::now();

        try {
            DB::table(Tag::PIVOT_TABLE)->insert(array_map(fn (Tag $tag): array => [
                'tag_id' => $tag->id,
                'taggable_type' => $record->getMorphClass(),
                'taggable_id' => $record->getKey(),
                'created_at' => $now,
            ], $tags));
        } catch (QueryException $exception) {
            throw $exception->getCode() === self::INTEGRITY_VIOLATION ? $this->changedByOthers() : $exception;
        }
    }

    private function changedByOthers(): ValidationException
    {
        return ValidationException::withMessages([
            'tags' => __('The tags were changed by someone else at the same time. Reload and try again.'),
        ]);
    }
}
