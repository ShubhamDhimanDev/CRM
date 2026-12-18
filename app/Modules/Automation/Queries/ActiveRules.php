<?php

namespace App\Modules\Automation\Queries;

use App\Modules\Automation\Models\AutomationRule;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The runnable rules of a trigger, cached under `automation:rules:{version}`
 * (DES-0008 "Automation registry"). Every rule change bumps the version
 * after commit, so no process reads rules that were never committed and
 * every worker sees the change on its next trigger. The cache holds the raw
 * attributes (plain arrays), since the cache store unserialises no objects.
 */
class ActiveRules
{
    /**
     * Cache key of the rules version.
     */
    public const string VERSION_KEY = 'automation:rules-version';

    /**
     * Cached rule lists expire after a day even without a change.
     */
    private const int TTL_SECONDS = 86400;

    public function __construct(private readonly Cache $cache) {}

    /**
     * Runnable rules of the trigger, oldest first.
     *
     * @return Collection<int, AutomationRule>
     */
    public function forTrigger(string $trigger): Collection
    {
        $version = $this->cache->get(self::VERSION_KEY);

        if (! is_string($version)) {
            $this->cache->add(self::VERSION_KEY, Str::random(16));
            $version = $this->cache->get(self::VERSION_KEY);
        }

        $load = fn (): array => AutomationRule::query()
            ->runnable()
            ->where('trigger', $trigger)
            ->orderBy('id')
            ->get()
            ->map(fn (AutomationRule $rule): array => $rule->getAttributes())
            ->all();

        $rows = is_string($version)
            ? $this->cache->remember("automation:rules:{$version}:{$trigger}", self::TTL_SECONDS, $load)
            : $load();

        return AutomationRule::hydrate(array_values($rows));
    }

    /**
     * Makes every cached rule list stale after the current transaction commits.
     */
    public static function refresh(): void
    {
        DB::afterCommit(fn () => app(Cache::class)->forever(self::VERSION_KEY, Str::random(16)));
    }
}
