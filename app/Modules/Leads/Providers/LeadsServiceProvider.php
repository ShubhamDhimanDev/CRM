<?php

namespace App\Modules\Leads\Providers;

use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Platform\Contracts\ModuleRegistry;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class LeadsServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Relation::enforceMorphMap([
            LeadSource::ALIAS => LeadSource::class,
            LeadSubmission::ALIAS => LeadSubmission::class,
            ChannelRule::ALIAS => ChannelRule::class,
            ServiceArea::ALIAS => ServiceArea::class,
            AssignmentRule::ALIAS => AssignmentRule::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(LeadsModule::class);
        });
    }
}
