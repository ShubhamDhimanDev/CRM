<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Models\User;
use App\Modules\Platform\Actions\SyncRecordTags;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\Tag;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Lets a record carry tags from the install's shared vocabulary (DES-0005
 * C7, "Tags").
 *
 * The record type is the model's morph alias (DES-0003 A9) and needs a
 * `Data\RecordType` with `tags` in the record type registry. Tags change
 * only through `Actions\SyncRecordTags` (or the `syncTags()`,
 * `attachTags()` and `detachTags()` shortcuts), which creates missing tags
 * and audits `<entity>.tags_changed`; the caller authorises the record
 * type's update permission on the record. Lists filter by tag with the
 * `whereTags()` scope, an `EXISTS` probe on the unique (`tag_id`,
 * `taggable_type`, `taggable_id`) index.
 *
 * Deleting the record detaches its tags; a soft delete keeps them.
 *
 * @mixin Model
 */
trait HasTags
{
    public static function bootHasTags(): void
    {
        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::registerModelEvent('forceDeleted', function (self $model): void {
                $model->purgeTags();
            });

            return;
        }

        static::deleted(function (self $model): void {
            $model->purgeTags();
        });
    }

    /**
     * The record's tags, by name.
     *
     * @return MorphToMany<Tag, $this>
     */
    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', Tag::PIVOT_TABLE)
            ->withPivot('created_at')
            ->orderBy('tags.normalized_name');
    }

    /**
     * Replaces the record's tags with the given names, creating missing tags.
     *
     * @param  list<string>  $names
     * @return array{added: list<string>, removed: list<string>}
     *
     * @throws ValidationException keyed `tags`
     */
    public function syncTags(array $names, ?User $actor = null): array
    {
        return app(SyncRecordTags::class)->handle($this, $names, $actor);
    }

    /**
     * Adds the given tags, creating missing ones; other tags stay.
     *
     * @param  list<string>  $names
     * @return array{added: list<string>, removed: list<string>}
     *
     * @throws ValidationException keyed `tags`
     */
    public function attachTags(array $names, ?User $actor = null): array
    {
        return app(SyncRecordTags::class)->attach($this, $names, $actor);
    }

    /**
     * Removes the given tags; other tags stay. Unknown names are ignored.
     *
     * @param  list<string>  $names
     * @return array{added: list<string>, removed: list<string>}
     */
    public function detachTags(array $names, ?User $actor = null): array
    {
        return app(SyncRecordTags::class)->detach($this, $names, $actor);
    }

    /**
     * Detaches every tag of this record. Bulk deletes that bypass model
     * events must detach tags themselves.
     */
    public function purgeTags(): void
    {
        $this->tags()->detach();
        $this->unsetRelation('tags');
    }

    /**
     * Only records whose tags match: `has_any_of`, `has_all_of` and
     * `has_none_of` take a list of tag ids; `empty` (no tags) and
     * `not_empty` take none. `has_none_of` includes untagged records.
     *
     * @param  Builder<self>  $query
     * @param  array<array-key, mixed>  $tagIds  Positive integers
     *
     * @throws InvalidArgumentException when the operator is not supported or the tag ids are missing or malformed
     */
    #[Scope]
    protected function whereTags(Builder $query, FilterOperator $operator, array $tagIds = []): void
    {
        match ($operator) {
            FilterOperator::Empty => $query->whereNotExists($this->tagRows()),
            FilterOperator::NotEmpty => $query->whereExists($this->tagRows()),
            FilterOperator::HasAnyOf => $query->whereExists($this->tagRows(self::tagFilterIds($tagIds))),
            FilterOperator::HasNoneOf => $query->whereNotExists($this->tagRows(self::tagFilterIds($tagIds))),
            FilterOperator::HasAllOf => array_map(fn (int $id) => $query->whereExists($this->tagRows([$id])), self::tagFilterIds($tagIds)),
            default => throw new InvalidArgumentException("Tags cannot be filtered with the [{$operator->value}] operator."),
        };
    }

    /**
     * The correlated subquery of the record's pivot rows, optionally of the given tags only.
     *
     * @param  list<int>|null  $tagIds
     * @return Closure(QueryBuilder): void
     */
    private function tagRows(?array $tagIds = null): Closure
    {
        return function (QueryBuilder $rows) use ($tagIds): void {
            $rows->selectRaw('1')
                ->from(Tag::PIVOT_TABLE.' as tgf')
                ->where('tgf.taggable_type', $this->getMorphClass())
                ->whereColumn('tgf.taggable_id', $this->getQualifiedKeyName());

            if ($tagIds !== null) {
                $rows->whereIn('tgf.tag_id', $tagIds);
            }
        };
    }

    /**
     * @param  array<array-key, mixed>  $tagIds
     * @return list<int>
     *
     * @throws InvalidArgumentException
     */
    private static function tagFilterIds(array $tagIds): array
    {
        $ids = [];

        foreach ($tagIds as $id) {
            if (! is_int($id) || $id < 1) {
                throw new InvalidArgumentException('A tag filter needs a list of positive tag ids.');
            }

            $ids[$id] = $id;
        }

        return $ids === [] ? throw new InvalidArgumentException('A tag filter needs a list of positive tag ids.') : array_values($ids);
    }
}
