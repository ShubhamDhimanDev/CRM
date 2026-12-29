<?php

namespace App\Modules\Pipelines\Providers;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Activities\Data\TimelineTarget;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Queries\AutomationLog;
use App\Modules\Contacts\Contracts\CompanyPanelRegistry;
use App\Modules\Contacts\Contracts\ContactAccessContributors;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Contracts\ContactPanelRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Pipelines\Access\CompanyDealsPanel;
use App\Modules\Pipelines\Access\ContactDealsPanel;
use App\Modules\Pipelines\Access\ContactsThroughDeals;
use App\Modules\Pipelines\Access\ContactsWithDeals;
use App\Modules\Pipelines\Access\DealCompanyPanel;
use App\Modules\Pipelines\Access\DealsOfErasedContact;
use App\Modules\Pipelines\Access\DealsOfMergedContact;
use App\Modules\Pipelines\Actions\DealTimeline;
use App\Modules\Pipelines\Automation\CustomerHasNoLaterDeal;
use App\Modules\Pipelines\Automation\DealEnteredStageTrigger;
use App\Modules\Pipelines\Automation\DealIsInStage;
use App\Modules\Pipelines\Automation\DealIsLost;
use App\Modules\Pipelines\Automation\DealIsOpen;
use App\Modules\Pipelines\Automation\DealLostTrigger;
use App\Modules\Pipelines\Automation\LostReasonIsNot;
use App\Modules\Pipelines\Contracts\DealDeletionGuards;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Contracts\StagePurposeRegistry;
use App\Modules\Pipelines\Data\DealPanel;
use App\Modules\Pipelines\Data\Settings\PipelineBoardSettings;
use App\Modules\Pipelines\Data\Settings\PipelineLabelsSettings;
use App\Modules\Pipelines\Database\PackSeeders\LostReasonsSeeder;
use App\Modules\Pipelines\Database\PackSeeders\PipelinesSeeder;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Listeners\NotifyDealWon;
use App\Modules\Pipelines\Listeners\NotifyNewDealOwner;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\LostReason;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Pipelines\PipelinesModule;
use App\Modules\Pipelines\Policies\DealPolicy;
use App\Modules\Pipelines\Queries\DealList;
use App\Modules\Pipelines\Queries\DealMoneyValues;
use App\Modules\Pipelines\Queries\DealSearch;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\SearchProviderRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Model;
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

        $this->callAfterResolving(SearchProviderRegistry::class, function (SearchProviderRegistry $providers): void {
            $providers->register(DealSearch::class);
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(DealList::class)->definition());
        });

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(DealTimeline::STAGE_CHANGED, __('Stage changed'), 'kanban', countsAsContact: true),
                new TimelineEntryType(DealTimeline::OWNER_CHANGED, __('Owner changed'), 'users'),
                new TimelineEntryType(DealTimeline::WON, __('Won'), 'trophy'),
                new TimelineEntryType(DealTimeline::LOST, __('Lost'), 'circle-x'),
                new TimelineEntryType(DealTimeline::REOPENED, __('Reopened'), 'rotate-ccw'),
            );
        });

        $this->callAfterResolving(TimelineTargetRegistry::class, function (TimelineTargetRegistry $targets): void {
            $targets->register(new TimelineTarget(
                alias: Deal::ALIAS,
                contactId: fn (Model $deal): ?int => $deal instanceof Deal ? $deal->contact_id : null,
                teamId: fn (Model $deal): ?int => $deal instanceof Deal ? $deal->team_id : null,
                ownerId: fn (Model $deal): ?int => $deal instanceof Deal ? $deal->owner_id : null,
                title: fn (Model $deal): string => $deal instanceof Deal ? $deal->title : '',
                url: fn (Model $deal): string => route('deals.show', $deal, absolute: false),
                openOf: fn (array $contactIds): iterable => Deal::query()
                    ->whereIn('contact_id', $contactIds)
                    ->where('status', DealStatus::Open)
                    ->orderByDesc('id')
                    ->get(),
            ));
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addTrigger(new DealEnteredStageTrigger, new DealLostTrigger);
            $automation->addCondition($this->app->make(DealIsOpen::class), new DealIsInStage, new DealIsLost, new LostReasonIsNot, new CustomerHasNoLaterDeal);
        });

        $this->callAfterResolving(DealPanelRegistry::class, function (DealPanelRegistry $panels): void {
            $panels->register($this->app->make(DealCompanyPanel::class)->panel(), new DealPanel(
                key: 'pipelines.scheduled_steps',
                label: __('Planned automatic steps'),
                module: PipelinesModule::key(),
                component: 'automation/scheduled-steps',
                props: function (Deal $deal, User $user): ?array {
                    $steps = app(AutomationLog::class)->waitingFor($user, $deal);
                    $regional = app(Settings::class)->get(RegionalSettings::class);

                    return $steps === [] ? null : ['steps' => $steps, 'timezone' => $regional->timezone, 'locale' => $regional->locale];
                },
                order: 90,
                permission: AutomationLog::VIEW_PERMISSION,
            ));
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: NotifyNewDealOwner::TYPE,
                label: 'Deal assigned to me',
                description: 'When somebody else makes you the owner of a deal.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Push],
            ), new NotificationType(
                key: NotifyDealWon::TYPE,
                label: 'Deal won',
                description: 'When somebody else wins a deal, for managers of its team and for accounts.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail],
            ));
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'pipelines.board',
                label: 'Board',
                route: 'pipelines.board.index',
                icon: 'kanban',
                module: PipelinesModule::key(),
                permission: Deal::VIEW_PERMISSION,
                order: 10,
            ), new NavigationItem(
                key: 'pipelines.deals',
                label: fn (): string => $this->app->make(Settings::class)->get(PipelineLabelsSettings::class)->plural,
                route: 'deals.index',
                icon: 'handshake',
                module: PipelinesModule::key(),
                permission: Deal::VIEW_PERMISSION,
                order: 15,
            ), new NavigationItem(
                key: 'pipelines.pipelines',
                label: 'Pipelines',
                route: 'pipelines.admin.index',
                icon: 'kanban',
                module: PipelinesModule::key(),
                permission: 'pipelines.pipeline.update',
                area: NavigationArea::Admin,
                group: AdminGroup::Sales->value,
                order: 10,
            ), new NavigationItem(
                key: 'pipelines.lost-reasons',
                label: 'Lost reasons',
                route: 'pipelines.lost-reasons.index',
                icon: 'circle-x',
                module: PipelinesModule::key(),
                permission: 'pipelines.pipeline.update',
                area: NavigationArea::Admin,
                group: AdminGroup::Sales->value,
                order: 15,
            ));
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(
                new SettingsSection(
                    key: PipelineLabelsSettings::group(), module: PipelinesModule::key(), label: 'Deal names', group: AdminGroup::Sales, order: 20,
                    page: 'pipelines/admin/settings/labels', permission: 'pipelines.settings.update', settingsClass: PipelineLabelsSettings::class,
                    description: 'What deals are called across the app, such as "Job" and "Jobs".',
                ),
                new SettingsSection(
                    key: PipelineBoardSettings::group(), module: PipelinesModule::key(), label: 'Board', group: AdminGroup::Sales, order: 30,
                    page: 'pipelines/admin/settings/board', permission: 'pipelines.settings.update', settingsClass: PipelineBoardSettings::class,
                    description: 'How long won and lost deals stay on the board.',
                ),
            );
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

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(DealsOfErasedContact::class);
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(DealsOfMergedContact::class);
        });

        $this->callAfterResolving(CompanyPanelRegistry::class, function (CompanyPanelRegistry $panels): void {
            $panels->register($this->app->make(CompanyDealsPanel::class)->panel());
        });

        $this->callAfterResolving(ContactPanelRegistry::class, function (ContactPanelRegistry $panels): void {
            $panels->register($this->app->make(ContactDealsPanel::class)->panel());
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->register(PipelinesSeeder::class, LostReasonsSeeder::class);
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
                title: fn (Model $deal): string => $deal instanceof Deal ? $deal->title : '',
                url: fn (Model $deal): string => route('deals.show', $deal, absolute: false),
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
            $scoped('pipelines.deal.reopen', 'Reopen deals', 'Reopen deals that were lost.', $managed),
            $scoped('pipelines.deal.delete', 'Delete deals', 'Delete deals.', $worked),
            $scoped('pipelines.deal.export', 'Export deals', 'Download the deals list as a CSV file.', $managed),
            new PermissionDefinition(
                name: 'pipelines.pipeline.update',
                label: 'Manage pipelines',
                description: 'Create, rename, reorder and archive pipelines, their stages and the lost reasons.',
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
