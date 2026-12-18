<?php

namespace App\Modules\Notifications\Providers;

use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\NotificationsModule;
use App\Modules\Platform\Contracts\ModuleRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class NotificationsServiceProvider extends ServiceProvider
{
    /**
     * Register services: the type registry modules fill, and the channel
     * registry with the two built-in channels (in-app and mail). Web push
     * registers itself in TASK-0036.
     */
    public function register(): void
    {
        $this->app->singleton(NotificationTypeRegistry::class);

        $this->app->singleton(NotificationChannelRegistry::class, function (): NotificationChannelRegistry {
            $channels = new NotificationChannelRegistry;
            $channels->register(NotificationChannel::Database, 'database');
            $channels->register(NotificationChannel::Mail, 'mail');

            return $channels;
        });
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

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(NotificationsModule::class);
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [Notification::class]])->dailyAt('03:00')->onOneServer();
        });
    }
}
