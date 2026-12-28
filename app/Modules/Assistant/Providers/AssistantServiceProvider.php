<?php

namespace App\Modules\Assistant\Providers;

use App\Modules\Assistant\Actions\CreateSigningKeys;
use App\Modules\Assistant\Actions\DeleteUnusedClients;
use App\Modules\Assistant\Actions\RecordConnection;
use App\Modules\Assistant\AssistantModule;
use App\Modules\Assistant\Contracts\AdminActionRegistry;
use App\Modules\Assistant\Mcp\CoreActions;
use App\Modules\Assistant\Mcp\RecordActions;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use DateInterval;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\AuthCode;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;

class AssistantServiceProvider extends ServiceProvider
{
    public const string PERMISSION = 'assistant.connection.use';

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(AdminActionRegistry::class);

        // Only the routes that connecting Claude needs (routes/web.php, routes/mcp.php).
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;

        // The keys are made on first use, so that an install needs no extra step.
        foreach ([AuthorizationServer::class, ResourceServer::class] as $server) {
            $this->app->beforeResolving($server, fn () => $this->app->make(CreateSigningKeys::class)->handle());
        }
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
        $this->loadRoutesFrom(__DIR__.'/../routes/mcp.php');

        // Claude renews its access by itself; unused for 30 days, it ends.
        Passport::tokensExpireIn(new DateInterval('PT1H'));
        Passport::refreshTokensExpireIn(new DateInterval('P30D'));
        Passport::authorizationView('assistant.authorize');
        AuthCode::created(fn (AuthCode $code) => $this->app->make(RecordConnection::class)->handle($code));

        $this->callAfterResolving(AdminActionRegistry::class, function (AdminActionRegistry $actions): void {
            $actions->add(...CoreActions::all(), ...RecordActions::all());
        });

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(AssistantModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(new PermissionDefinition(
                name: self::PERMISSION,
                label: 'Connect Claude',
                description: 'Connect their own Claude, which can then read and change in the CRM what they may themselves.',
                group: 'Claude',
                defaultRoles: [DefaultRole::Admin->value],
            ));
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'assistant.connections',
                label: 'Claude',
                route: 'assistant.connections.index',
                icon: 'bot',
                module: AssistantModule::key(),
                permission: self::PERMISSION,
                area: NavigationArea::Admin,
                group: AdminGroup::Integrations->value,
                order: 50,
            ));
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('passport:purge')->dailyAt('03:00')->onOneServer();
            $schedule->call(fn () => $this->app->make(DeleteUnusedClients::class)->handle())->name('assistant:delete-unused-clients')->dailyAt('03:10')->onOneServer();
        });
    }
}
