<?php

namespace App\Modules\Contacts\Providers;

use App\Modules\Contacts\Actions\ContactImporter;
use App\Modules\Contacts\Console\Commands\EraseDeletedContactsCommand;
use App\Modules\Contacts\ContactsModule;
use App\Modules\Contacts\Contracts\CompanyPanelRegistry;
use App\Modules\Contacts\Contracts\ContactAccessContributors;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactImportExtensions;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Contracts\ContactPanelRegistry;
use App\Modules\Contacts\Data\Settings\CompanyAssetSettings;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Policies\CompanyPolicy;
use App\Modules\Contacts\Policies\ContactPolicy;
use App\Modules\Contacts\Queries\CompanyList;
use App\Modules\Contacts\Queries\CompanyMoneyValues;
use App\Modules\Contacts\Queries\CompanySearch;
use App\Modules\Contacts\Queries\ContactList;
use App\Modules\Contacts\Queries\ContactSearch;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\SearchProviderRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ContactsServiceProvider extends ServiceProvider
{
    public const string LIST_KEY = ContactList::KEY;

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(CompanyPanelRegistry::class);
        $this->app->singleton(ContactAccessContributors::class);
        $this->app->singleton(ContactDeletionGuards::class);
        $this->app->singleton(ContactErasureParticipants::class);
        $this->app->singleton(ContactMergeParticipants::class);
        $this->app->singleton(ContactImportExtensions::class);
        $this->app->singleton(ContactPanelRegistry::class);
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

        Gate::policy(Contact::class, ContactPolicy::class);
        Gate::policy(Company::class, CompanyPolicy::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('contacts:erase-deleted')->dailyAt('03:30')->onOneServer()->withoutOverlapping();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([EraseDeletedContactsCommand::class]);
        }

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(SearchProviderRegistry::class, function (SearchProviderRegistry $providers): void {
            $providers->register(ContactSearch::class);
            $providers->register(CompanySearch::class);
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(ContactList::class)->definition());
            $lists->define($this->app->make(CompanyList::class)->definition());
        });

        Relation::enforceMorphMap([
            Contact::ALIAS => Contact::class,
            Company::ALIAS => Company::class,
            CompanyAsset::ALIAS => CompanyAsset::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(ContactsModule::class);
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'contacts.contacts',
                label: 'Contacts',
                route: 'contacts.index',
                icon: 'contact',
                module: ContactsModule::key(),
                permission: Contact::VIEW_PERMISSION,
                order: 20,
            ), new NavigationItem(
                key: 'contacts.companies',
                label: 'Companies',
                route: 'companies.index',
                icon: 'building-2',
                module: ContactsModule::key(),
                permission: Company::VIEW_PERMISSION,
                order: 21,
            ));
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: CompanyAssetSettings::group(), module: ContactsModule::key(), label: 'Company assets', group: AdminGroup::Sales, order: 22,
                page: 'contacts/admin/settings/company-assets', permission: 'contacts.settings.update', settingsClass: CompanyAssetSettings::class,
                description: 'What the things your customers own are called, such as "Vehicle" and "Registration".',
            ));
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->registerSettingsGroups(CompanyAssetSettings::class);
        });

        $this->callAfterResolving(MoneyValueRegistry::class, function (MoneyValueRegistry $registry): void {
            $registry->register(CompanyMoneyValues::class);
        });

        $this->callAfterResolving(ImporterRegistry::class, function (ImporterRegistry $importers): void {
            $importers->register(ContactImporter::class);
        });

        $this->callAfterResolving(RecordTypeRegistry::class, function (RecordTypeRegistry $types): void {
            $types->register(new RecordType(
                alias: Contact::ALIAS,
                label: 'Contact',
                pluralLabel: 'Contacts',
                model: Contact::class,
                customFields: true,
                tags: true,
                updatePermission: 'contacts.contact.update',
                title: fn (Model $contact): string => $contact instanceof Contact ? $contact->display_name : '',
                url: fn (Model $contact): string => route('contacts.show', $contact, absolute: false),
            ), new RecordType(
                alias: Company::ALIAS,
                label: 'Company',
                pluralLabel: 'Companies',
                model: Company::class,
                customFields: true,
                tags: true,
                updatePermission: Company::UPDATE_PERMISSION,
                title: fn (Model $company): string => $company instanceof Company ? $company->name : '',
                url: fn (Model $company): string => route('companies.show', $company, absolute: false),
            ), new RecordType(
                alias: CompanyAsset::ALIAS,
                label: 'Company asset',
                pluralLabel: 'Company assets',
                model: CompanyAsset::class,
                customFields: true,
                onDocuments: true,
                title: fn (Model $asset): string => $asset instanceof CompanyAsset ? $asset->identifier : '',
                url: fn (Model $asset): string => $asset instanceof CompanyAsset ? route('companies.show', $asset->company_id, absolute: false) : '',
            ));
        });
    }

    /**
     * Contacts' permissions with the DES-0007 default grants (DES-0003
     * roles): agents their own contacts and no export, managers their
     * team's, admins all; accounts see all and field technicians their own.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        $scoped = fn (string $name, string $label, string $description, array $scopes): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: 'Contacts',
            scoped: true,
            defaultScopes: $scopes,
        );

        return [
            $scoped('contacts.contact.view', 'View contacts', 'See contacts and their details.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
                DefaultRole::Agent->value => VisibilityScope::Own,
                DefaultRole::Accounts->value => VisibilityScope::All,
                DefaultRole::FieldTechnician->value => VisibilityScope::Own,
            ]),
            new PermissionDefinition(
                name: 'contacts.contact.create',
                label: 'Create contacts',
                description: 'Add new contacts.',
                group: 'Contacts',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ),
            $scoped('contacts.contact.update', 'Edit contacts', 'Change contact details, custom fields and tags.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
                DefaultRole::Agent->value => VisibilityScope::Own,
            ]),
            $scoped('contacts.contact.delete', 'Delete contacts', 'Delete contacts that have no deals.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
                DefaultRole::Agent->value => VisibilityScope::Own,
            ]),
            new PermissionDefinition(
                name: 'contacts.contact.merge',
                label: 'Merge contacts',
                description: 'Merge duplicate contacts into one.',
                group: 'Contacts',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value],
            ),
            new PermissionDefinition(
                name: 'contacts.contact.erase',
                label: 'Erase personal data',
                description: 'Remove everything about a person for good. It cannot be undone.',
                group: 'Contacts',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            $scoped('contacts.contact.export', 'Export contacts', 'Download the contacts list as a CSV file.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
            ]),
            new PermissionDefinition(
                name: ContactImporter::PERMISSION,
                label: 'Import contacts',
                description: 'Add contacts from a CSV file and fill in missing details of existing ones.',
                group: 'Contacts',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            $scoped(Company::VIEW_PERMISSION, 'View companies', 'See companies, what they own and their payment terms. The company of a contact somebody can see is included.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
                DefaultRole::Agent->value => VisibilityScope::Own,
                DefaultRole::Accounts->value => VisibilityScope::All,
                DefaultRole::FieldTechnician->value => VisibilityScope::Own,
            ]),
            new PermissionDefinition(
                name: Company::CREATE_PERMISSION,
                label: 'Create companies',
                description: 'Add new companies.',
                group: 'Contacts',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ),
            $scoped(Company::UPDATE_PERMISSION, 'Edit companies', 'Change the details of companies and what they own.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
                DefaultRole::Agent->value => VisibilityScope::Own,
            ]),
            $scoped(Company::DELETE_PERMISSION, 'Delete companies', 'Delete companies that have no contacts.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
            ]),
            new PermissionDefinition(
                name: Company::TERMS_PERMISSION,
                label: 'Set payment terms of companies',
                description: 'Set when a company pays, its credit limit and whether it is on hold.',
                group: 'Contacts',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
            new PermissionDefinition(
                name: 'contacts.settings.update',
                label: 'Edit contact settings',
                description: 'Change what the assets of companies are called.',
                group: 'Contacts',
                defaultRoles: [DefaultRole::Admin->value],
            ),
        ];
    }
}
