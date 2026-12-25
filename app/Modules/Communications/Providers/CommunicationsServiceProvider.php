<?php

namespace App\Modules\Communications\Providers;

use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Communications\Access\ContactsWithMessages;
use App\Modules\Communications\Access\MessagesOfMergedContact;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Automation\ContactReachable;
use App\Modules\Communications\Automation\SendCustomerMessageStep;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Database\PackSeeders\TemplatesSeeder;
use App\Modules\Communications\MergeFields\BrandMergeFields;
use App\Modules\Communications\MergeFields\ContactMergeFields;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CommunicationsServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(TemplateRegistry::class);
        $this->app->singleton(MergeFieldProviderRegistry::class);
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

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'communications.templates',
                label: __('Message templates'),
                route: 'communications.templates.index',
                icon: 'mail',
                module: CommunicationsModule::key(),
                permission: SaveMessageTemplate::PERMISSION,
                area: NavigationArea::Admin,
                group: AdminGroup::Communications->value,
                order: 10,
            ));
        });

        Relation::enforceMorphMap([
            MessageTemplate::ALIAS => MessageTemplate::class,
            CustomerMessage::ALIAS => CustomerMessage::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(CommunicationsModule::class);
        });

        $this->callAfterResolving(MergeFieldProviderRegistry::class, function (MergeFieldProviderRegistry $fields): void {
            $fields->register(BrandMergeFields::class, ContactMergeFields::class);
        });

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(SendCustomerMessage::EMAIL_SENT, __('Email sent'), 'mail', countsAsContact: true),
                new TimelineEntryType(SendCustomerMessage::EMAIL_NOT_SENT, __('Email not sent'), 'circle-x'),
            );
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addCondition($this->app->make(ContactReachable::class));
            $automation->addAction($this->app->make(SendCustomerMessageStep::class));
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(MessagesOfMergedContact::class);
        });

        $this->callAfterResolving(ContactDeletionGuards::class, function (ContactDeletionGuards $guards): void {
            $guards->register(ContactsWithMessages::class);
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->register(TemplatesSeeder::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(new PermissionDefinition(
                name: SaveMessageTemplate::PERMISSION,
                label: 'Manage message templates',
                description: 'Change the texts of the emails and SMS messages sent to customers, and switch them on or off.',
                group: 'Communications',
                defaultRoles: [DefaultRole::Admin->value],
            ));
        });
    }
}
