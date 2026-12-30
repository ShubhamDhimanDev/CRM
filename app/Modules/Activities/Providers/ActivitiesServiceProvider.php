<?php

namespace App\Modules\Activities\Providers;

use App\Models\User;
use App\Modules\Activities\Access\ActivitiesOfErasedContact;
use App\Modules\Activities\Access\TasksOfMergedContact;
use App\Modules\Activities\Access\TimelineOfMergedContact;
use App\Modules\Activities\Actions\CompleteTask;
use App\Modules\Activities\Actions\EndPhoneCall;
use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Activities\ActivitiesModule;
use App\Modules\Activities\Automation\CreateTaskStep;
use App\Modules\Activities\Automation\DailyAgendaTrigger;
use App\Modules\Activities\Automation\SendDailyAgendasStep;
use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\Settings\AgendaSettings;
use App\Modules\Activities\Data\Settings\PhoneSettings;
use App\Modules\Activities\Data\Settings\TaskTypesSettings;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Activities\Data\TimelineTarget;
use App\Modules\Activities\Jobs\SendDailyAgenda;
use App\Modules\Activities\Listeners\NotifyMissedCall;
use App\Modules\Activities\Listeners\NotifyTaskAssignee;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Activities\Models\Task;
use App\Modules\Activities\Policies\ActivityPolicy;
use App\Modules\Activities\Policies\TaskPolicy;
use App\Modules\Activities\Queries\DayTasks;
use App\Modules\Activities\Queries\TaskList;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Platform\Contracts\DashboardRegistry;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTraceErasers;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\DashboardSection;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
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

class ActivitiesServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(TimelineEntryTypeRegistry::class);
        $this->app->singleton(TimelineTargetRegistry::class);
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

        Relation::enforceMorphMap([
            Activity::ALIAS => Activity::class,
            Task::ALIAS => Task::class,
            PhoneCall::ALIAS => PhoneCall::class,
        ]);

        Gate::policy(Activity::class, ActivityPolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(ManualEntryRules::NOTE, __('Note'), 'sticky-note', component: 'activities/note', isManual: true),
                new TimelineEntryType(ManualEntryRules::CALL, __('Call'), 'phone', countsAsContact: true, component: 'activities/call', isManual: true),
                new TimelineEntryType(EndPhoneCall::MISSED, __('Missed call'), 'phone-missed'),
                new TimelineEntryType(CompleteTask::TIMELINE_TYPE, __('Task completed'), 'list-checks'),
                new TimelineEntryType(TimelineEntryType::CONTACT_POSSIBLE_DUPLICATE, __('Possible duplicate'), 'users'),
                new TimelineEntryType(TimelineEntryType::CONTACTS_MERGED, __('Contacts merged'), 'users'),
            );
        });

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(ActivitiesOfErasedContact::class);
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [PhoneCall::class]])->dailyAt('03:10')->onOneServer();
        });

        $this->callAfterResolving(RecordTraceErasers::class, function (RecordTraceErasers $erasers): void {
            $erasers->register(ActivitiesOfErasedContact::class);
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(TimelineOfMergedContact::class);
            $participants->register(TasksOfMergedContact::class);
        });

        $this->callAfterResolving(TimelineTargetRegistry::class, function (TimelineTargetRegistry $targets): void {
            $targets->register(new TimelineTarget(
                alias: Contact::ALIAS,
                contactId: fn (Model $contact): int => (int) $contact->getKey(),
                listsByContact: true,
                title: fn (Model $contact): string => $contact instanceof Contact ? $contact->display_name : '',
                url: fn (Model $contact): string => route('contacts.show', $contact, absolute: false),
            ));
        });

        $this->callAfterResolving(DashboardRegistry::class, function (DashboardRegistry $dashboard): void {
            $dashboard->register(new DashboardSection(
                key: 'activities.day',
                label: __('Your day\'s tasks'),
                module: ActivitiesModule::key(),
                component: 'tasks/day-tasks',
                props: fn (User $user): array => app(DayTasks::class)->handle($user),
                order: 2,
                permission: Task::VIEW_PERMISSION,
            ));
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->taskPermissions());
            $permissions->register(new PermissionDefinition(
                name: ActivityPolicy::MANAGE_PERMISSION,
                label: 'Manage notes and call logs',
                description: 'Edit anyone\'s notes and delete anyone\'s notes and call logs.',
                group: 'Activities',
                defaultRoles: [DefaultRole::Admin->value],
            ), new PermissionDefinition(
                name: 'activities.settings.update',
                label: 'Change task and phone settings',
                description: 'Change the types of task, the daily agenda, and who answers calls to the business number.',
                group: 'Activities',
                defaultRoles: [DefaultRole::Admin->value],
            ));
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->registerSettingsGroups(TaskTypesSettings::class, AgendaSettings::class, PhoneSettings::class);
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addRecurringTrigger($this->app->make(DailyAgendaTrigger::class));
            $automation->addAction($this->app->make(CreateTaskStep::class), $this->app->make(SendDailyAgendasStep::class));
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: TaskTypesSettings::group(), module: ActivitiesModule::key(), label: 'Task types', group: AdminGroup::Sales, order: 69,
                page: 'activities/admin/settings/task-types', permission: 'activities.settings.update', settingsClass: TaskTypesSettings::class,
                description: 'The kinds of task people choose from.',
            ));
            $sections->add(new SettingsSection(
                key: AgendaSettings::group(), module: ActivitiesModule::key(), label: 'Daily agenda', group: AdminGroup::Sales, order: 70,
                page: 'activities/admin/settings/agenda', permission: 'activities.settings.update', settingsClass: AgendaSettings::class,
                description: 'The email with the tasks of the day.',
            ));
            $sections->add(new SettingsSection(
                key: PhoneSettings::group(), module: ActivitiesModule::key(), label: 'Phone calls', group: AdminGroup::Sales, order: 71,
                page: 'activities/admin/settings/phone', permission: 'activities.settings.update', settingsClass: PhoneSettings::class,
                description: 'Who answers calls to the business number.',
            ));
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: NotifyTaskAssignee::TYPE,
                label: 'Task assigned to me',
                description: 'When somebody else gives you a task.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Push],
            ), new NotificationType(
                key: SendDailyAgenda::TYPE,
                label: 'Daily agenda',
                description: 'Every business day, your tasks that are due today or overdue.',
                channels: [NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: NotifyMissedCall::TYPE,
                label: 'Missed call',
                description: 'When a customer with an open deal of yours calls the business number and nobody answers.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push, NotificationChannel::Sms],
                defaults: [NotificationChannel::Push],
            ));
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'activities.tasks',
                label: 'Tasks',
                route: 'activities.tasks.index',
                icon: 'list-checks',
                module: ActivitiesModule::key(),
                permission: Task::VIEW_PERMISSION,
                order: 30,
            ));
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(TaskList::class)->definition());
        });

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(ActivitiesModule::class);
        });
    }

    /**
     * Everyone who can be given a task sees their own by default.
     *
     * @return list<PermissionDefinition>
     */
    private function taskPermissions(): array
    {
        $worked = [
            DefaultRole::Admin->value => VisibilityScope::All,
            DefaultRole::Manager->value => VisibilityScope::Team,
            DefaultRole::Agent->value => VisibilityScope::Own,
        ];
        $scoped = fn (string $name, string $label, string $description, array $scopes): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: 'Activities',
            scoped: true,
            defaultScopes: $scopes,
        );

        return [
            $scoped(Task::VIEW_PERMISSION, 'View tasks', 'See tasks and complete the ones they have to do.', [
                ...$worked,
                DefaultRole::Accounts->value => VisibilityScope::Own,
                DefaultRole::FieldTechnician->value => VisibilityScope::Own,
            ]),
            new PermissionDefinition(
                name: Task::CREATE_PERMISSION,
                label: 'Create tasks',
                description: 'Add tasks for themselves or for others.',
                group: 'Activities',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ),
            $scoped(Task::UPDATE_PERMISSION, 'Edit tasks', 'Change, complete, cancel and reassign tasks.', $worked),
            $scoped(Task::DELETE_PERMISSION, 'Delete tasks', 'Delete tasks.', $worked),
        ];
    }
}
