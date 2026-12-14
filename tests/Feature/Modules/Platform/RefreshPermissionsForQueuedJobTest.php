<?php

use App\Models\User;
use App\Modules\Platform\Actions\RefreshAuthorization;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CheckReportExportInJob implements ShouldQueue
{
    use Queueable;

    /**
     * @var list<bool>
     */
    public static array $results = [];

    public function __construct(public User $user) {}

    public function handle(): void
    {
        self::$results[] = $this->user->can('testing.report.export');
    }
}

beforeEach(function () {
    CheckReportExportInJob::$results = [];
    config(['queue.default' => 'database']);
});

/**
 * What another process does when an admin revokes a grant through a
 * Platform Action: the database row goes, the shared permission cache is
 * forgotten and the authorization version is bumped. This worker's in-memory
 * permission map is not touched.
 */
function revokeAllGrantsInAnotherProcess(): void
{
    DB::table('role_has_permissions')->delete();
    Cache::forget(config('permission.cache.key'));
    Cache::forever(RefreshAuthorization::VERSION_KEY, app(RefreshAuthorization::class)->version() + 1);
}

function workOneJob(): void
{
    test()->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->assertSuccessful();
}

it('sees a grant revoked in another process at the next job of a running worker', function () {
    app(PermissionRegistry::class)->register(
        new PermissionDefinition('testing.report.export', 'Export reports', 'Download reports as CSV.', 'Reports'),
    );
    $role = Role::factory()->create();
    $role->givePermissionTo(Permission::factory()->create(['name' => 'testing.report.export']));
    $user = User::factory()->create()->assignRole($role);

    CheckReportExportInJob::dispatch($user);
    workOneJob();
    revokeAllGrantsInAnotherProcess();
    CheckReportExportInJob::dispatch($user);
    workOneJob();

    expect(CheckReportExportInJob::$results)->toBe([true, false]);
});
