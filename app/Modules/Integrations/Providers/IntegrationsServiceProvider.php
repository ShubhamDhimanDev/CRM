<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Integrations\Jobs\QueueConnectionHealthChecks;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Policies\IntegrationConnectionPolicy;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class IntegrationsServiceProvider extends ServiceProvider
{
    /**
     * Register services: the provider registry adapters register with.
     */
    public function register(): void
    {
        $this->app->singleton(ProviderRegistry::class);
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

        Relation::enforceMorphMap([
            'integrations.connection' => IntegrationConnection::class,
        ]);

        Gate::policy(IntegrationConnection::class, IntegrationConnectionPolicy::class);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(IntegrationsModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'integrations.connections',
                label: 'Connections',
                route: 'integrations.connections.index',
                icon: 'plug',
                module: IntegrationsModule::key(),
                permission: 'integrations.connection.view',
                area: NavigationArea::Admin,
                group: AdminGroup::Integrations->value,
                order: 10,
            ));
        });

        /*
         * Secrets typed into a connect or edit form are never flashed back
         * to the session when validation fails (DES-0004 "Secrets handling").
         */
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->dontFlash('credentials');
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new QueueConnectionHealthChecks, QueueName::Integrations->value)
                ->hourly()
                ->name('integrations:health-checks')
                ->onOneServer();
        });

        /*
         * Providers and extensions register providers when the registry is
         * first resolved; resolving it once every provider has booted tags
         * every adapter in every process, so consumers find them with
         * `app()->tagged(Contract::class)`.
         */
        $this->app->booted(function (): void {
            $this->app->make(ProviderRegistry::class);
        });
    }

    /**
     * Integrations' permissions (DES-0004 "Authorization & tenancy").
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        return [
            new PermissionDefinition(
                name: 'integrations.connection.view',
                label: 'View integration connections',
                description: 'See the connected services, their status and when they were last checked.',
                group: 'Connections',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'integrations.connection.manage',
                label: 'Manage integration connections',
                description: 'Connect services, change their keys and settings, and disconnect them.',
                group: 'Connections',
                defaultRoles: [DefaultRole::Admin->value],
            ),
        ];
    }
}
