<?php

namespace App\Modules\Contacts\Providers;

use App\Modules\Contacts\ContactsModule;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Data\RecordType;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class ContactsServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Relation::enforceMorphMap([
            Contact::ALIAS => Contact::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(ContactsModule::class);
        });

        /*
         * The update permission is declared with the rest of Contacts'
         * permissions (TASK-0049); until then nobody edits custom values.
         */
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
}
