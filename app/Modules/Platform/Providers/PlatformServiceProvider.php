<?php

namespace App\Modules\Platform\Providers;

use App\Models\User;
use App\Modules\Platform\Console\Commands\SyncPermissionsCommand;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Http\Middleware\ApplyBrandConfig;
use App\Modules\Platform\Http\Middleware\CaptureRequestContext;
use App\Modules\Platform\Http\Middleware\EnsureModuleEnabled;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\PlatformModule;
use App\Modules\Platform\Policies\PermissionGate;
use App\Modules\Platform\Queries\SettingsReader;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->registerSettings();
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(NavigationRegistry::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        $this->callAfterResolving(HttpKernel::class, function (HttpKernel $kernel): void {
            if ($kernel instanceof Kernel) {
                $kernel->appendMiddlewareToGroup('web', CaptureRequestContext::class);
                $kernel->prependMiddlewareToGroup('web', ApplyBrandConfig::class);
            }
        });

        Relation::morphMap([
            'platform.setting' => Setting::class,
        ]);

        $this->bootAuthorization();
        $this->bootModules();

        if ($this->app->runningInConsole()) {
            $this->registerDevProcesses();
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('queue:prune-failed --hours=720')->daily()->onOneServer();
        });
    }

    /**
     * The settings reader is scoped, so values are memoised per request and
     * per queued job (DES-0002 S4). Modules register their money stores in
     * the money value registry for the settings locks (P9). `APP_NAME` is
     * kept aside before `ApplyBrandConfig` replaces `app.name`: it is only
     * the brand fallback.
     */
    private function registerSettings(): void
    {
        $this->app->scoped(Settings::class, SettingsReader::class);
        $this->app->singleton(MoneyValueRegistry::class);

        config([BrandSettings::FALLBACK_NAME_CONFIG_KEY => config('app.name')]);
    }

    /**
     * Roles and permissions (DES-0003, TASK-0017): the enforced morph map with
     * the aliases of the users, roles and permissions (A9), Platform's
     * permission declarations, the one `Gate::before` rule (A1) and the sync
     * command. `enforceMorphMap` merges, so other aliases registered by any
     * provider are kept.
     */
    private function bootAuthorization(): void
    {
        Relation::enforceMorphMap([
            'platform.user' => User::class,
            'platform.role' => Role::class,
            'platform.permission' => Permission::class,
        ]);

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->platformPermissions());
        });

        Gate::before(fn (User $user, string $ability, array $arguments = []): ?bool => $this->app->make(PermissionGate::class)->before($user, $ability, $arguments));

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPermissionsCommand::class]);
        }
    }

    /**
     * Modules (ADR-0009 section 5, DES-0002 "Registries", TASK-0018): Platform's
     * own definition and navigation items, and the `module:<key>` route
     * middleware alias every module route group uses.
     */
    private function bootModules(): void
    {
        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(PlatformModule::class);
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(
                new NavigationItem(key: 'platform.dashboard', label: 'Dashboard', route: 'dashboard', icon: 'layout-grid', module: PlatformModule::key(), order: 0),
                new NavigationItem(key: 'platform.settings', label: 'Settings', route: 'profile.edit', icon: 'settings', module: PlatformModule::key(), area: NavigationArea::User),
            );
        });

        $this->app->make(Router::class)->aliasMiddleware(EnsureModuleEnabled::ALIAS, EnsureModuleEnabled::class);
    }

    /**
     * Platform's permissions (DES-0003 "Platform permissions (Phase 1)"); the
     * Admin role gets all of them by default.
     *
     * @return list<PermissionDefinition>
     */
    private function platformPermissions(): array
    {
        $permission = fn (string $name, string $label, string $description, string $group, bool $managesAccess = false): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: $group,
            defaultRoles: [DefaultRole::Admin->value],
            managesAccess: $managesAccess,
        );

        return [
            $permission('platform.settings.update', 'Edit settings', 'Change brand, business, regional and email settings.', 'Settings'),
            new PermissionDefinition(
                name: 'platform.commerce_settings.update',
                label: 'Edit commerce settings',
                description: 'Change tax rates, payment terms, bank details and numbering.',
                group: 'Settings',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
            $permission('platform.module.update', 'Switch modules', 'Turn optional modules on and off.', 'Modules'),
            $permission('platform.user.view', 'View users', 'See the users list and user details.', 'Users'),
            $permission('platform.user.invite', 'Invite users', 'Invite new users and resend or revoke invitations.', 'Users', managesAccess: true),
            $permission('platform.user.update', 'Manage users', 'Change users\' roles and teams, and deactivate or reactivate users.', 'Users', managesAccess: true),
            $permission('platform.role.view', 'View roles', 'See roles and the permission matrix.', 'Roles'),
            $permission('platform.role.update', 'Manage roles', 'Create, rename and delete roles and edit the permission matrix.', 'Roles', managesAccess: true),
            $permission('platform.team.view', 'View teams', 'See the team tree and team members.', 'Teams'),
            $permission('platform.team.update', 'Manage teams', 'Create, move and archive teams and change memberships.', 'Teams', managesAccess: true),
            $permission('platform.audit.view', 'View the audit log', 'Read the audit log of every change.', 'Audit log'),
            $permission('platform.custom_field.update', 'Manage custom fields', 'Create, change and archive custom fields.', 'Custom fields'),
            $permission('platform.tag.update', 'Manage tags', 'Rename, recolour and merge tags.', 'Tags'),
        ];
    }

    /**
     * Make `composer run dev` (`php artisan dev`) run a worker for every named
     * queue in priority order and the scheduler, like a server does (TASK-0039).
     */
    private function registerDevProcesses(): void
    {
        DevCommands::artisan('queue:listen --queue='.QueueName::priorityList().' --tries=1 --timeout=0', 'queue');
        DevCommands::artisan('schedule:work', 'scheduler');
    }
}
