<?php

namespace App\Modules\Platform\Providers;

use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Http\Middleware\CaptureRequestContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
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
            }
        });

        if ($this->app->runningInConsole()) {
            $this->registerDevProcesses();
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('queue:prune-failed --hours=720')->daily()->onOneServer();
        });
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
