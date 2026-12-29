<?php

namespace App\Modules\Catalogue\Providers;

use App\Modules\Catalogue\Actions\ItemImporter;
use App\Modules\Catalogue\CatalogueModule;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\CataloguePriceChange;
use App\Modules\Catalogue\Models\Promotion;
use App\Modules\Catalogue\Models\StockMovement;
use App\Modules\Catalogue\Queries\CatalogueMoneyValues;
use App\Modules\Catalogue\Queries\ItemList;
use App\Modules\Catalogue\Queries\ItemSearch;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\SearchProviderRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CatalogueServiceProvider extends ServiceProvider
{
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
            CatalogueItem::ALIAS => CatalogueItem::class,
            CataloguePriceChange::ALIAS => CataloguePriceChange::class,
            Promotion::ALIAS => Promotion::class,
            StockMovement::ALIAS => StockMovement::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(CatalogueModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(RecordTypeRegistry::class, function (RecordTypeRegistry $types): void {
            $types->register(new RecordType(
                alias: CatalogueItem::ALIAS,
                label: 'Catalogue item',
                pluralLabel: 'Catalogue items',
                model: CatalogueItem::class,
                customFields: true,
                onDocuments: true,
                restrictedAttributes: ['cost_price' => CatalogueItem::VIEW_COST_PERMISSION],
            ));
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(ItemList::class)->definition());
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'catalogue.items',
                label: 'Catalogue',
                route: 'catalogue.items.index',
                icon: 'package',
                module: CatalogueModule::key(),
                permission: CatalogueItem::VIEW_PERMISSION,
                order: 25,
            ));
        });

        $this->callAfterResolving(SearchProviderRegistry::class, function (SearchProviderRegistry $providers): void {
            $providers->register(ItemSearch::class);
        });

        $this->callAfterResolving(ImporterRegistry::class, function (ImporterRegistry $importers): void {
            $importers->register(ItemImporter::class);
        });

        $this->callAfterResolving(MoneyValueRegistry::class, function (MoneyValueRegistry $registry): void {
            $registry->register(CatalogueMoneyValues::class);
        });
    }

    /**
     * The catalogue permissions with their DES-0009 default grants. Items
     * belong to nobody, so none is scoped.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        return [
            new PermissionDefinition(
                name: CatalogueItem::VIEW_PERMISSION,
                label: 'View the catalogue',
                description: 'See and export products and services with their sell prices.',
                group: 'Catalogue',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value, DefaultRole::Accounts->value],
            ),
            new PermissionDefinition(
                name: CatalogueItem::VIEW_COST_PERMISSION,
                label: 'View cost prices',
                description: 'See what products and services cost the business.',
                group: 'Catalogue',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Accounts->value],
            ),
            new PermissionDefinition(
                name: CatalogueItem::UPDATE_PERMISSION,
                label: 'Manage the catalogue',
                description: 'Add, change, import and archive products and services, and change many prices at once.',
                group: 'Catalogue',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: CatalogueItem::UPDATE_STOCK_PERMISSION,
                label: 'Change stock levels',
                description: 'Enter how many of a product are on hand, were received or were taken out.',
                group: 'Catalogue',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value],
            ),
            new PermissionDefinition(
                name: Promotion::UPDATE_PERMISSION,
                label: 'Manage promotions',
                description: 'Add, change and switch off promotions, which lower the prices of new quotes by themselves.',
                group: 'Catalogue',
                defaultRoles: [DefaultRole::Admin->value],
            ),
        ];
    }
}
