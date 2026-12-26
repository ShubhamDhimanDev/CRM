<?php

namespace App\Modules\Contacts\Providers;

use App\Modules\Contacts\Actions\ContactImporter;
use App\Modules\Contacts\Console\Commands\EraseDeletedContactsCommand;
use App\Modules\Contacts\ContactsModule;
use App\Modules\Contacts\Contracts\ContactAccessContributors;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Contracts\ContactPanelRegistry;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Policies\ContactPolicy;
use App\Modules\Contacts\Queries\ContactList;
use App\Modules\Contacts\Queries\ContactSearch;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\SearchProviderRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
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
        $this->app->singleton(ContactAccessContributors::class);
        $this->app->singleton(ContactDeletionGuards::class);
        $this->app->singleton(ContactErasureParticipants::class);
        $this->app->singleton(ContactMergeParticipants::class);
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
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(ContactList::class)->definition());
        });

        Relation::enforceMorphMap([
            Contact::ALIAS => Contact::class,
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
            ));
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
        ];
    }
}
