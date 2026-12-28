<?php

namespace App\Modules\Notifications\Providers;

use App\Modules\Notifications\Access\AlertsOfErasedRecords;
use App\Modules\Notifications\Console\Commands\GenerateVapidKeysCommand;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Listeners\NotifyBackupFailed;
use App\Modules\Notifications\Listeners\NotifyExportRequester;
use App\Modules\Notifications\Listeners\NotifyImportStarter;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Notifications\WebPushChannel;
use App\Modules\Notifications\NotificationsModule;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\RecordTraceErasers;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Minishlink\WebPush\WebPush;

class NotificationsServiceProvider extends ServiceProvider
{
    /**
     * Register services: the type registry modules fill, and the channel
     * registry with the built-in channels: in-app, mail and, once the install
     * has push keys (`notifications:vapid`), web push.
     */
    public function register(): void
    {
        $this->app->singleton(NotificationTypeRegistry::class);

        $this->app->singleton(NotificationChannelRegistry::class, function (): NotificationChannelRegistry {
            $channels = new NotificationChannelRegistry;
            $channels->register(NotificationChannel::Database, 'database');
            $channels->register(NotificationChannel::Mail, 'mail');

            if (config('services.web_push.public_key') && config('services.web_push.private_key')) {
                $channels->register(NotificationChannel::Push, WebPushChannel::class);
            }

            return $channels;
        });

        $this->app->bind(WebPush::class, function (): WebPush {
            $factory = new HttpFactory;

            return new WebPush(
                auth: ['VAPID' => [
                    'subject' => config()->string('services.web_push.subject'),
                    'publicKey' => config()->string('services.web_push.public_key'),
                    'privateKey' => config()->string('services.web_push.private_key'),
                ]],
                client: new Client(['connect_timeout' => 3, 'timeout' => 10, 'allow_redirects' => false]),
                requestFactory: $factory,
                streamFactory: $factory,
            );
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->callAfterResolving(RecordTraceErasers::class, function (RecordTraceErasers $erasers): void {
            $erasers->register(AlertsOfErasedRecords::class);
        });

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateVapidKeysCommand::class]);
        }

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(NotificationsModule::class);
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: NotifyExportRequester::TYPE,
                label: 'My export is ready',
                description: 'When a large CSV file you asked for is ready or could not be made.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: NotifyBackupFailed::TYPE,
                label: 'Backup failed',
                description: 'When a backup could not be made or copied off the server.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: NotifyImportStarter::TYPE,
                label: 'My import is finished',
                description: 'When a CSV file you imported is finished or had to stop.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail],
            ));
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [Notification::class]])->dailyAt('03:00')->onOneServer();
        });
    }
}
