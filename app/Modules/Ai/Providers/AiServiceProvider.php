<?php

namespace App\Modules\Ai\Providers;

use App\Models\User;
use App\Modules\Ai\Access\SummariesOfErasedContact;
use App\Modules\Ai\AiModule;
use App\Modules\Ai\Data\Settings\AiSettings;
use App\Modules\Ai\Models\DealSummary;
use App\Modules\Ai\Queries\AiHelp;
use App\Modules\Ai\Queries\SummaryOfDeal;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Data\DealPanel;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

class AiServiceProvider extends ServiceProvider
{
    private const string SETTINGS_PERMISSION = 'ai.settings.update';

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        Relation::enforceMorphMap([DealSummary::ALIAS => DealSummary::class]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(AiModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(
                new PermissionDefinition(
                    name: AiHelp::PERMISSION,
                    label: 'Use AI summaries and drafts',
                    description: 'Ask the connected AI service to sum up a deal or draft an answer. Each time costs a little and sends the deal or conversation to that service.',
                    group: 'AI help',
                    defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
                ),
                new PermissionDefinition(
                    name: self::SETTINGS_PERMISSION,
                    label: 'Change the AI help settings',
                    description: 'Choose what the AI service is used for and what it knows about the business.',
                    group: 'AI help',
                    defaultRoles: [DefaultRole::Admin->value],
                ),
            );
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: AiSettings::group(), module: AiModule::key(), label: 'AI help', group: AdminGroup::Communications, order: 80,
                page: 'ai/admin/settings/help', permission: self::SETTINGS_PERMISSION, settingsClass: AiSettings::class,
                description: 'Summaries of deals and drafts of answers, written by an AI service.',
                props: fn (AiHelp $help): array => [
                    'service' => $help->service()?->label(),
                    'connectUrl' => request()->user()?->can('integrations.connection.manage') === true ? route('integrations.connections.index', absolute: false) : null,
                ],
            ));
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->registerSettingsGroups(AiSettings::class);
        });

        $this->callAfterResolving(DealPanelRegistry::class, function (DealPanelRegistry $panels): void {
            $panels->register(new DealPanel(
                key: 'ai.summary',
                label: __('AI summary'),
                module: AiModule::key(),
                component: 'ai/deal-summary',
                props: fn (Deal $deal, User $user): ?array => $this->app->make(SummaryOfDeal::class)->panel($deal, $user),
                order: 1,
                permission: AiHelp::PERMISSION,
            ));
        });

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(SummariesOfErasedContact::class);
        });

        // Communications does not know this module, so its composers learn here whether to offer a draft.
        Inertia::share('canDraftReplies', function (): bool {
            $user = request()->user();

            return $user instanceof User
                && request()->routeIs('communications.chats.*', 'contacts.show', 'deals.show')
                && $this->app->make(AiHelp::class)->forDrafts($user) !== null;
        });
    }
}
