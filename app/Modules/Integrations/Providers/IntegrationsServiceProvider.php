<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Console\Commands\ReplayWebhooksCommand;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Integrations\Jobs\ProviderJob;
use App\Modules\Integrations\Jobs\QueueConnectionHealthChecks;
use App\Modules\Integrations\Listeners\NotifyConnectionProblem;
use App\Modules\Integrations\Listeners\NotifyWebhookFailed;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Policies\IntegrationConnectionPolicy;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->loadRoutesFrom(__DIR__.'/../routes/webhooks.php');

        /*
         * Per sender too, so forged calls cannot use up a provider's share.
         */
        RateLimiter::for('webhooks', function (Request $request): Limit {
            $provider = $request->route('provider');

            return Limit::perMinute(600)->by((is_string($provider) ? $provider : '').'|'.$request->ip());
        });
        RateLimiter::for(ProviderJob::RATE_LIMITER, fn (ProviderJob $job): Limit => Limit::perMinute(ProviderJob::REQUESTS_PER_MINUTE)->by((string) $job->connectionId));

        Relation::enforceMorphMap([
            'integrations.connection' => IntegrationConnection::class,
            'integrations.webhook_call' => WebhookCall::class,
        ]);

        Gate::policy(IntegrationConnection::class, IntegrationConnectionPolicy::class);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(IntegrationsModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(
                new NotificationType(
                    key: NotifyConnectionProblem::TYPE,
                    label: 'Connection problem',
                    description: 'When a connected service stops working or no longer accepts its keys.',
                    channels: [NotificationChannel::Database, NotificationChannel::Mail],
                    defaults: [NotificationChannel::Mail],
                ),
                new NotificationType(
                    key: NotifyWebhookFailed::TYPE,
                    label: 'Incoming data not processed',
                    description: 'When data sent by a connected service cannot be processed after its last try.',
                    channels: [NotificationChannel::Database, NotificationChannel::Mail],
                    defaults: [NotificationChannel::Mail],
                ),
            );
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
            $schedule->command('model:prune', ['--model' => [WebhookCall::class]])->dailyAt('03:00')->onOneServer();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ReplayWebhooksCommand::class]);
        }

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
