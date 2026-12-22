<?php

namespace App\Modules\Pipelines\Providers;

use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Pipelines\Queries\DealMoneyValues;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Data\RecordType;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class PipelinesServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Relation::enforceMorphMap([
            Deal::ALIAS => Deal::class,
            Pipeline::ALIAS => Pipeline::class,
            PipelineStage::ALIAS => PipelineStage::class,
            LostReason::ALIAS => LostReason::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(PipelinesModule::class);
        });

        /*
         * The update permission is declared with the rest of Pipelines'
         * permissions (TASK-0051); until then nobody edits custom values.
         */
        $this->callAfterResolving(RecordTypeRegistry::class, function (RecordTypeRegistry $types): void {
            $types->register(new RecordType(
                alias: Deal::ALIAS,
                label: 'Deal',
                pluralLabel: 'Deals',
                model: Deal::class,
                customFields: true,
                tags: true,
                onDocuments: true,
                updatePermission: 'pipelines.deal.update',
            ));
        });

        /*
         * Registered whether or not the module is enabled: stored values
         * stay stored (DES-0002 P9).
         */
        $this->callAfterResolving(MoneyValueRegistry::class, function (MoneyValueRegistry $registry): void {
            $registry->register(DealMoneyValues::class);
        });
    }
}
