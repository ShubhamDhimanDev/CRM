<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Models\Team;
use Carbon\CarbonInterval;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The cached team tree and each user's visible team ids (DES-0003 A4,
 * "Record visibility" cache table). Computed in PHP from the `(id, parent_id)`
 * pairs, so no recursive SQL is needed (ADR-0007).
 *
 * | Cache key                                                        | Content                     | Invalidation                                  |
 * | ---------------------------------------------------------------- | --------------------------- | --------------------------------------------- |
 * | `platform:teams:tree-version`                                    | the tree version            | replaced on team create, move or archive      |
 * | `platform:teams:member-version:{userId}`                         | the user's member version   | replaced when that user's memberships change  |
 * | `platform:teams:tree:{treeVersion}`                              | all `(id, parent_id)` pairs | a new tree version                            |
 * | `platform:teams:visible:{treeVersion}:{memberVersion}:{userId}`  | the user's visible ids      | a new tree version or a new member version    |
 *
 * Versions are random strings, not counters, so an evicted version key can
 * never bring back entries of an older tree or older memberships. Both
 * versions are read before the database, so a reader that loaded old rows
 * while a change committed writes its result under the old versions, where
 * nothing reads it again (REV-0008 finding 1). Entries expire after a day,
 * so the keys of old versions do not pile up.
 *
 * Bound per request and per queued job: reads are memoised. The team Actions
 * invalidate after their transaction commits.
 */
class TeamTree
{
    public const string VERSION_KEY = 'platform:teams:tree-version';

    /**
     * @var array<int, int|null>|null
     */
    private ?array $parents = null;

    /**
     * @var array<int, list<int>>
     */
    private array $visible = [];

    private ?string $version = null;

    public function __construct(private Cache $cache) {}

    /**
     * Every team's parent id, keyed by team id, archived teams included.
     *
     * @return array<int, int|null>
     */
    public function parents(): array
    {
        return $this->parents ??= $this->cachedParents();
    }

    /**
     * The ids of the user's teams (archived included) and of all their
     * descendants, sorted.
     *
     * @return list<int>
     */
    public function visibleTeamIds(int $userId): array
    {
        if (array_key_exists($userId, $this->visible)) {
            return $this->visible[$userId];
        }

        return $this->visible[$userId] = $this->cache->remember(
            $this->visibleKey($userId),
            CarbonInterval::day(),
            fn (): array => self::withDescendants($this->parents(), self::membershipsOf($userId)),
        );
    }

    /**
     * The tree changed (team created, moved or archived): after commit, every
     * cached tree and visible-id entry is replaced by a new tree version.
     */
    public function treeChanged(): void
    {
        DB::afterCommit(function (): void {
            $this->cache->forever(self::VERSION_KEY, (string) Str::ulid());
            $this->forgetMemoised();
        });
    }

    /**
     * The user's memberships changed: after commit, their member version is
     * replaced, so their cached visible ids are never read again.
     */
    public function membershipsChanged(int $userId): void
    {
        DB::afterCommit(function () use ($userId): void {
            $this->cache->forever($this->memberVersionKey($userId), (string) Str::ulid());
            unset($this->visible[$userId]);
        });
    }

    /**
     * Drops the values memoised in this request or job; the shared cache is kept.
     */
    public function forgetMemoised(): void
    {
        $this->parents = null;
        $this->visible = [];
        $this->version = null;
    }

    /**
     * The given teams and all their descendants, sorted.
     *
     * @param  array<int, int|null>  $parents  Parent id keyed by team id
     * @param  list<int>  $teamIds
     * @return list<int>
     */
    public static function withDescendants(array $parents, array $teamIds): array
    {
        $children = [];

        foreach ($parents as $id => $parentId) {
            if ($parentId !== null) {
                $children[$parentId][] = $id;
            }
        }

        $found = [];
        $pending = $teamIds;

        while ($pending !== []) {
            $id = array_pop($pending);

            if (isset($found[$id])) {
                continue;
            }

            $found[$id] = true;

            foreach ($children[$id] ?? [] as $childId) {
                $pending[] = $childId;
            }
        }

        $ids = array_keys($found);
        sort($ids);

        return $ids;
    }

    /**
     * Every team's parent id, keyed by team id, read from the database and not
     * from the cache; the team Actions decide on these (DES-0003 amendment
     * 2026-12-14, D8).
     *
     * @return array<int, int|null>
     */
    public static function freshParents(): array
    {
        return self::normaliseParents(Team::query()->toBase()->pluck('parent_id', 'id')->all());
    }

    /**
     * The ids of the user's teams and all their descendants, sorted, read
     * from the database and not from the cache; the limit to one's own
     * teams is decided on these (DES-0003 amendment 2026-12-21, D9).
     *
     * @return list<int>
     */
    public static function freshVisibleTeamIds(int $userId): array
    {
        return self::withDescendants(self::freshParents(), self::membershipsOf($userId));
    }

    /**
     * How deep the team sits: a root team is at depth 1.
     *
     * @param  array<int, int|null>  $parents  Parent id keyed by team id
     */
    public static function depthOf(array $parents, int $teamId): int
    {
        $depth = 0;
        $seen = [];

        for ($id = $teamId; $id !== null && ! isset($seen[$id]); $id = $parents[$id] ?? null) {
            $seen[$id] = true;
            $depth++;
        }

        return $depth;
    }

    /**
     * How many levels the team and its descendants span: a team without
     * children spans 1.
     *
     * @param  array<int, int|null>  $parents  Parent id keyed by team id
     */
    public static function heightOf(array $parents, int $teamId): int
    {
        $height = 1;

        foreach (self::withDescendants($parents, [$teamId]) as $id) {
            $levels = 1;

            for ($current = $id; $current !== $teamId && $current !== null && $levels <= count($parents); $current = $parents[$current] ?? null) {
                $levels++;
            }

            $height = max($height, $levels);
        }

        return $height;
    }

    /**
     * @return array<int, int|null>
     */
    private function cachedParents(): array
    {
        return $this->cache->remember(
            'platform:teams:tree:'.$this->version(),
            CarbonInterval::day(),
            fn (): array => self::freshParents(),
        );
    }

    /**
     * @param  array<array-key, mixed>  $rows
     * @return array<int, int|null>
     */
    private static function normaliseParents(array $rows): array
    {
        $parents = [];

        foreach ($rows as $id => $parentId) {
            $parents[(int) $id] = is_numeric($parentId) ? (int) $parentId : null;
        }

        return $parents;
    }

    /**
     * @return list<int>
     */
    private static function membershipsOf(int $userId): array
    {
        return array_values(DB::table('team_user')
            ->where('user_id', $userId)
            ->pluck('team_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * Reads both versions, so call it before reading the database.
     */
    private function visibleKey(int $userId): string
    {
        $memberVersion = $this->cache->rememberForever($this->memberVersionKey($userId), fn (): string => (string) Str::ulid());

        return 'platform:teams:visible:'.$this->version().':'.$memberVersion.':'.$userId;
    }

    private function memberVersionKey(int $userId): string
    {
        return 'platform:teams:member-version:'.$userId;
    }

    private function version(): string
    {
        if ($this->version !== null) {
            return $this->version;
        }

        return $this->version = $this->cache->rememberForever(self::VERSION_KEY, fn (): string => (string) Str::ulid());
    }
}
