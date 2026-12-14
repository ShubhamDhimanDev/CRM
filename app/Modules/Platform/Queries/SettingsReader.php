<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Models\Setting;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The `Contracts\Settings` implementation (DES-0002 S3, S4).
 *
 * All groups are loaded with one query and cached forever under one key;
 * this object is bound as a scoped instance, so values are memoised per
 * request and per queued job and a long-running worker sees a change at its
 * next job. `Actions\UpdateSettings` forgets the cache after commit.
 *
 * Two rules keep the cache from serving values that were never committed or
 * were already replaced (REV-0005 finding 1):
 *
 * - The cache is written only after commit (`DB::afterCommit`), so a read
 *   inside a transaction that rolls back never reaches the shared cache;
 *   the memo is dropped on rollback (`Listeners\ForgetSettingsOnRollback`).
 * - The cached payloads carry the version token that was current before
 *   they were loaded. `forget()` replaces the token, so payloads loaded
 *   before another process committed a change no longer match and are
 *   reloaded, even when they are written to the cache after that change.
 */
final class SettingsReader implements Settings
{
    public const string CACHE_KEY = 'platform:settings';

    public const string VERSION_KEY = 'platform:settings:version';

    /**
     * Stored payloads keyed by group, once loaded.
     *
     * @var array<string, array<array-key, mixed>>|null
     */
    private ?array $stored = null;

    /**
     * Groups already built in this request or job.
     *
     * @var array<class-string<SettingsGroup>, SettingsGroup>
     */
    private array $groups = [];

    public function __construct(private readonly Cache $cache) {}

    /**
     * @template T of SettingsGroup
     *
     * @param  class-string<T>  $group
     * @return T
     */
    public function get(string $group): SettingsGroup
    {
        /** @var T $settings */
        $settings = $this->groups[$group] ??= self::resolve($group, $this->stored()[$group::group()] ?? []);

        return $settings;
    }

    public function forget(): void
    {
        $this->cache->forever(self::VERSION_KEY, self::newVersion());
        $this->cache->forget(self::CACHE_KEY);
        $this->forgetMemoised();
    }

    public function forgetMemoised(): void
    {
        $this->stored = null;
        $this->groups = [];
    }

    /**
     * A group built from a stored payload merged over its defaults. Stored
     * keys the group no longer knows are ignored (DES-0002 S3).
     *
     * @template T of SettingsGroup
     *
     * @param  class-string<T>  $group
     * @param  array<array-key, mixed>  $stored
     * @return T
     */
    public static function resolve(string $group, array $stored): SettingsGroup
    {
        $defaults = $group::defaults();

        return $group::fromArray([...$defaults, ...array_intersect_key($stored, $defaults)]);
    }

    /**
     * Every stored payload keyed by group: from the memo, else the cache when
     * its version matches (one cache round trip), else one query. On a fresh install, before the
     * `settings` table exists, every group reads as its defaults and nothing
     * is cached.
     *
     * @return array<string, array<array-key, mixed>>
     *
     * @throws QueryException when the database fails for another reason
     */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            $cached = $this->cache->many([self::VERSION_KEY, self::CACHE_KEY]);
            $version = $this->currentVersion($cached[self::VERSION_KEY] ?? null);
            $cached = $cached[self::CACHE_KEY] ?? null;

            if ($version !== null && is_array($cached) && ($cached['version'] ?? null) === $version && is_array($cached['payloads'] ?? null)) {
                /** @var array<string, array<array-key, mixed>> $payloads */
                $payloads = $cached['payloads'];

                return $this->stored = $payloads;
            }

            $payloads = $this->load();
        } catch (QueryException $exception) {
            if (Schema::hasTable('settings')) {
                throw $exception;
            }

            return $this->stored = [];
        }

        if ($version !== null) {
            DB::afterCommit(function () use ($version, $payloads): void {
                $this->cache->forever(self::CACHE_KEY, ['version' => $version, 'payloads' => $payloads]);
            });
        }

        return $this->stored = $payloads;
    }

    /**
     * The current version token, created on first use; null when the cache
     * cannot keep one (nothing is cached then).
     */
    private function currentVersion(mixed $version): ?string
    {
        if (! is_string($version) || $version === '') {
            $this->cache->add(self::VERSION_KEY, self::newVersion());
            $version = $this->cache->get(self::VERSION_KEY);
        }

        return is_string($version) && $version !== '' ? $version : null;
    }

    private static function newVersion(): string
    {
        return Str::random(32);
    }

    /**
     * @return array<string, array<array-key, mixed>>
     */
    private function load(): array
    {
        $payloads = [];

        foreach (Setting::query()->get(['group', 'payload']) as $setting) {
            $payloads[$setting->group] = $setting->payload;
        }

        return $payloads;
    }
}
