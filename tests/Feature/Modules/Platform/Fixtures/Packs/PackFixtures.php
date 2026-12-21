<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Packs;

use App\Modules\Platform\Console\ReleaseLock;
use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Queries\InstallEnvironment;
use Mockery;

/**
 * The test pack `testing-shop` and a passing environment check for the
 * install, upgrade and pack tests. `v1` is the pack as first released;
 * `v2` is a later release with new items and changed labels.
 */
final class PackFixtures
{
    public const string PACK = 'testing-shop';

    /**
     * Makes the given release of the test pack available next to the core packs.
     */
    public static function useRelease(string $release = 'v1'): PackRegistry
    {
        $packs = new PackRegistry;
        $packs->addPath(__DIR__.DIRECTORY_SEPARATOR.$release);

        app()->instance(PackRegistry::class, $packs);

        return $packs;
    }

    /**
     * Replaces the environment checks (PHP extensions, writable folders, the
     * storage link) with a passing result, so tests do not depend on the
     * machine and never link `public/storage`.
     *
     * @param  list<string>  $failures
     */
    public static function environment(array $failures = []): void
    {
        $environment = Mockery::mock(InstallEnvironment::class);
        $environment->shouldReceive('failures')->andReturn($failures);
        $environment->shouldReceive('storageLinkMissing')->andReturn(false);

        app()->instance(InstallEnvironment::class, $environment);
    }

    /**
     * Gives the commands a lock file of this test process, so test runs in
     * other processes and a real run on this machine never block each other.
     * Returns a second holder of the same lock, standing in for another run.
     */
    public static function releaseLock(): ReleaseLock
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'crm-release-testing-'.getmypid().'.lock';

        app()->bind(ReleaseLock::class, fn (): ReleaseLock => new ReleaseLock($path));

        return new ReleaseLock($path);
    }
}
