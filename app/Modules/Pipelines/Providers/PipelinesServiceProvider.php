<?php

namespace App\Modules\Pipelines\Providers;

use App\Modules\Contacts\Contracts\ContactAccessContributors;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Pipelines\Access\ContactsThroughDeals;
use App\Modules\Pipelines\Access\ContactsWithDeals;
use App\Modules\Pipelines\Contracts\DealDeletionGuards;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Contracts\StagePurposeRegistry;
use App\Modules\Pipelines\Data\Settings\PipelineBoardSettings;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Database\PackSeeders\PipelinesSeeder;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Pipelines\Policies\DealPolicy;
use App\Modules\Pipelines\Queries\DealList;
use App\Modules\Pipelines\Queries\DealMoneyValues;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PipelinesServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(StagePurposeRegistry::class);
        $this->app->singleton(DealDeletionGuards::class);
        $this->app->singleton(DealPanelRegistry::class);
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

        Gate::policy(Deal::class, DealPolicy::class);

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(DealList::class)->definition());
        });

        /*
         * Contacts asks these while Pipelines is on (DES-0007 K5): a deal
         * the user can see shows its contact, and a contact with deals
         * cannot be deleted.
         */
        $this->callAfterResolving(ContactAccessContributors::class, function (ContactAccessContributors $contributors): void {
            $contributors->register(ContactsThroughDeals::class);
        });

        $this->callAfterResolving(ContactDeletionGuards::class, function (ContactDeletionGuards $guards): void {
            $guards->register(ContactsWithDeals::class);
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->register(PipelinesSeeder::class);
            $sections->registerSettingsGroups(PipelineLabelsSettings::class, PipelineBoardSettings::class);
        });

        Relation::enforceMorphMap([
            Deal::ALIAS => Deal::class,
            Pipeline::ALIAS => Pipeline::class,
            PipelineStage::ALIAS => PipelineStage::class,
            LostReason::ALIAS => LostReason::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(PipelinesModule::class);
        });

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

    /**
     * The permissions (DES-0003 role table, DES-0007). Deals: agents work
     * their own deals and create; managers their team's, with assign,
     * reopen and export; admins all. Accounts see all deals, field
     * technicians their own. Pipeline setup and settings are for admins.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        $scoped = fn (string $name, string $label, string $description, array $scopes): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: 'Pipelines',
            scoped: true,
            defaultScopes: $scopes,
        );
        $worked = [
            DefaultRole::Admin->value => VisibilityScope::All,
            DefaultRole::Manager->value => VisibilityScope::Team,
            DefaultRole::Agent->value => VisibilityScope::Own,
        ];
        $managed = [
            DefaultRole::Admin->value => VisibilityScope::All,
            DefaultRole::Manager->value => VisibilityScope::Team,
        ];

        return [
            $scoped(Deal::VIEW_PERMISSION, 'View deals', 'See deals, their stage history and their details.', [
                ...$worked,
                DefaultRole::Accounts->value => VisibilityScope::All,
                DefaultRole::FieldTechnician->value => VisibilityScope::Own,
            ]),
            new PermissionDefinition(
                name: 'pipelines.deal.create',
                label: 'Create deals',
                description: 'Add deals by hand.',
                group: 'Pipelines',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ),
            $scoped('pipelines.deal.update', 'Edit deals', 'Change deals, move them between stages and close them as won or lost.', $worked),
            $scoped('pipelines.deal.assign', 'Assign deals', 'Give deals to another owner or team.', $managed),
            $scoped('pipelines.deal.reopen', 'Reopen deals', 'Reopen deals that were won or lost.', $managed),
            $scoped('pipelines.deal.delete', 'Delete deals', 'Delete deals.', $worked),
            $scoped('pipelines.deal.export', 'Export deals', 'Download the deals list as a CSV file.', $managed),
            new PermissionDefinition(
                name: 'pipelines.pipeline.update',
                label: 'Manage pipelines',
                description: 'Create, rename, reorder and archive pipelines and their stages.',
                group: 'Pipelines',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'pipelines.settings.update',
                label: 'Change pipeline settings',
                description: 'Change what deals are called and how long closed deals stay on the board.',
                group: 'Pipelines',
                defaultRoles: [DefaultRole::Admin->value],
            ),
        ];
    }
}
