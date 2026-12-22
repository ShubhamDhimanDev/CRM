<?php

namespace App\Modules\Contacts\Providers;

use App\Modules\Contacts\ContactsModule;
use App\Modules\Contacts\Contracts\ContactAccessContributors;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Policies\ContactPolicy;
use App\Modules\Contacts\Queries\ContactList;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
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

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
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

        $this->callAfterResolving(RecordTypeRegistry::class, function (RecordTypeRegistry $types): void {
            $types->register(new RecordType(
                alias: Contact::ALIAS,
                label: 'Contact',
                pluralLabel: 'Contacts',
                model: Contact::class,
                customFields: true,
                tags: true,
                updatePermission: 'contacts.contact.update',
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
            $scoped('contacts.contact.export', 'Export contacts', 'Download the contacts list as a CSV file.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
            ]),
        ];
    }
}
