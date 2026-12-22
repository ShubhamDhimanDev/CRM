<?php

namespace App\Modules\Activities\Providers;

use App\Modules\Activities\ActivitiesModule;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\Task;
use App\Modules\Platform\Contracts\ModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class ActivitiesServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Relation::enforceMorphMap([
            Activity::ALIAS => Activity::class,
            Task::ALIAS => Task::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(ActivitiesModule::class);
        });
    }
}
