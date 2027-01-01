<?php

namespace App\Modules\Scheduling\Providers;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Contracts\RecordSubjects;
use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Contacts\Contracts\CompanyPanelRegistry;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Contracts\ContactPanelRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Contracts\StagePurposeRegistry;
use App\Modules\Pipelines\Data\DealPanel;
use App\Modules\Pipelines\Data\StagePurpose;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Scheduling\Access\BookingsOfErasedContact;
use App\Modules\Scheduling\Access\BookingsOfMergedContact;
use App\Modules\Scheduling\Access\ContactsWithBookings;
use App\Modules\Scheduling\Access\ServiceReminderPanels;
use App\Modules\Scheduling\Access\ServiceRemindersOfErasedContact;
use App\Modules\Scheduling\Access\ServiceRemindersOfMergedContact;
use App\Modules\Scheduling\Actions\BookingTimeline;
use App\Modules\Scheduling\Actions\CompleteJob;
use App\Modules\Scheduling\Actions\CreateBooking;
use App\Modules\Scheduling\Automation\BookingCancelledTrigger;
use App\Modules\Scheduling\Automation\BookingCreatedTrigger;
use App\Modules\Scheduling\Automation\BookingIsScheduled;
use App\Modules\Scheduling\Automation\BookingRescheduledTrigger;
use App\Modules\Scheduling\Automation\JobCompletedTrigger;
use App\Modules\Scheduling\Automation\NextDayJobsTrigger;
use App\Modules\Scheduling\Automation\PlanServiceCallsStep;
use App\Modules\Scheduling\Automation\SendNextDayJobsStep;
use App\Modules\Scheduling\Automation\SendServiceRemindersStep;
use App\Modules\Scheduling\Automation\ServicesDueTrigger;
use App\Modules\Scheduling\Automation\TechnicianOnTheWayTrigger;
use App\Modules\Scheduling\Data\DueServices;
use App\Modules\Scheduling\Data\Settings\BookingWindowsSettings;
use App\Modules\Scheduling\Data\Settings\BusinessHoursSettings;
use App\Modules\Scheduling\Data\Settings\JobSheetSettings;
use App\Modules\Scheduling\Data\Settings\ServiceRemindersSettings;
use App\Modules\Scheduling\Data\Settings\TechnicianDigestSettings;
use App\Modules\Scheduling\Jobs\SendNextDayJobs;
use App\Modules\Scheduling\Jobs\SendServiceReminder;
use App\Modules\Scheduling\Listeners\NotifyTechnician;
use App\Modules\Scheduling\MergeFields\BookingMergeFields;
use App\Modules\Scheduling\MergeFields\ServiceMergeFields;
use App\Modules\Scheduling\Models\AddressLocation;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\BookingPhoto;
use App\Modules\Scheduling\Models\ServiceReminder;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use App\Modules\Scheduling\Models\Vehicle;
use App\Modules\Scheduling\Policies\BookingPolicy;
use App\Modules\Scheduling\Policies\ServiceReminderPolicy;
use App\Modules\Scheduling\Queries\BookingsOfDeal;
use App\Modules\Scheduling\Queries\BookingView;
use App\Modules\Scheduling\SchedulingModule;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SchedulingServiceProvider extends ServiceProvider
{
    private const string SETTINGS_PERMISSION = 'scheduling.settings.update';

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        Gate::policy(Booking::class, BookingPolicy::class);
        Gate::policy(ServiceReminder::class, ServiceReminderPolicy::class);

        Relation::enforceMorphMap([
            Booking::ALIAS => Booking::class,
            BookingPhoto::ALIAS => BookingPhoto::class,
            ServiceReminder::ALIAS => ServiceReminder::class,
            Technician::ALIAS => Technician::class,
            TechnicianBlock::ALIAS => TechnicianBlock::class,
            Vehicle::ALIAS => Vehicle::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(SchedulingModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->registerSettingsGroups(BusinessHoursSettings::class, BookingWindowsSettings::class, TechnicianDigestSettings::class, JobSheetSettings::class, ServiceRemindersSettings::class);
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [AddressLocation::class]])->dailyAt('03:25')->onOneServer();
        });

        $this->registerPages();
        $this->registerCustomerMessages();
        $this->registerAutomation();

        $this->callAfterResolving(RecordSubjects::class, function (RecordSubjects $subjects): void {
            $subjects->register(Deal::ALIAS, Booking::ALIAS, fn (Model $deal): array => array_values(Booking::query()->where('deal_id', $deal->getKey())->pluck('id')->all()));
        });

        $this->callAfterResolving(DealPanelRegistry::class, function (DealPanelRegistry $panels): void {
            $panels->register(new DealPanel(
                key: 'scheduling.deal_bookings',
                label: __('Booked jobs'),
                module: SchedulingModule::key(),
                component: 'scheduling/deal-bookings',
                props: fn (Deal $deal, User $user): array => app(BookingsOfDeal::class)->handle($deal, $user),
                order: 7,
                permission: Booking::VIEW_PERMISSION,
            ));
        });

        $this->callAfterResolving(ContactPanelRegistry::class, function (ContactPanelRegistry $panels): void {
            $panels->register($this->app->make(ServiceReminderPanels::class)->forContacts());
        });

        $this->callAfterResolving(CompanyPanelRegistry::class, function (CompanyPanelRegistry $panels): void {
            $panels->register($this->app->make(ServiceReminderPanels::class)->forCompanies());
        });

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(BookingTimeline::BOOKED, __('Job booked'), 'calendar-days'),
                new TimelineEntryType(BookingTimeline::RESCHEDULED, __('Job moved'), 'calendar-clock'),
                new TimelineEntryType(BookingTimeline::CANCELLED, __('Job cancelled'), 'calendar-x'),
                new TimelineEntryType(BookingTimeline::ON_THE_WAY, __('Technician on the way'), 'truck'),
                new TimelineEntryType(BookingTimeline::COMPLETED, __('Job done'), 'calendar-check', countsAsContact: true),
            );
        });

        $this->callAfterResolving(TimelineTargetRegistry::class, function (TimelineTargetRegistry $targets): void {
            $targets->registerPart(Booking::ALIAS, fn (Model $booking): ?Model => $booking instanceof Booking ? $booking->deal : null);
        });

        $this->callAfterResolving(StagePurposeRegistry::class, function (StagePurposeRegistry $purposes): void {
            $purposes->register(new StagePurpose(
                key: CreateBooking::STAGE_PURPOSE,
                label: __('Job booked'),
                module: SchedulingModule::key(),
                description: __('Deals move here when a job is booked.'),
            ));
            $purposes->register(new StagePurpose(
                key: CompleteJob::STAGE_PURPOSE,
                label: __('Job done'),
                module: SchedulingModule::key(),
                description: __('Deals move here when a booked job is completed.'),
            ));
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(
                new NotificationType(
                    key: NotifyTechnician::ASSIGNED,
                    label: 'Job booked for me',
                    description: 'When somebody else books a job for you.',
                    channels: [NotificationChannel::Database, NotificationChannel::Push],
                    defaults: [NotificationChannel::Push],
                ),
                new NotificationType(
                    key: NotifyTechnician::CHANGED,
                    label: 'My job moved or cancelled',
                    description: 'When somebody else moves or cancels a job of yours.',
                    channels: [NotificationChannel::Database, NotificationChannel::Push],
                    defaults: [NotificationChannel::Push],
                ),
                new NotificationType(
                    key: SendNextDayJobs::TYPE,
                    label: 'My jobs of the next day',
                    description: 'Before every working day, the jobs you have on it.',
                    channels: [NotificationChannel::Mail, NotificationChannel::Push],
                    defaults: [NotificationChannel::Mail, NotificationChannel::Push],
                ),
            );
        });

        $this->callAfterResolving(RecordTypeRegistry::class, function (RecordTypeRegistry $types): void {
            $types->register(new RecordType(
                alias: Booking::ALIAS,
                label: 'Booked job',
                pluralLabel: 'Booked jobs',
                model: Booking::class,
                title: fn (Model $booking): string => $booking instanceof Booking ? $booking->deal->title : '',
                url: fn (Model $booking): string => route('scheduling.bookings.show', $booking, absolute: false),
            ), new RecordType(
                alias: ServiceReminder::ALIAS,
                label: 'Service reminder',
                pluralLabel: 'Service reminders',
                model: ServiceReminder::class,
                title: fn (Model $reminder): string => $reminder instanceof ServiceReminder ? implode(', ', array_filter([$reminder->contact->display_name, $reminder->vehicleName()])) : '',
                url: fn (Model $reminder): string => $reminder instanceof ServiceReminder ? route('contacts.show', $reminder->contact_id, absolute: false) : '',
            ));
        });

        $this->callAfterResolving(ContactDeletionGuards::class, function (ContactDeletionGuards $guards): void {
            $guards->register(ContactsWithBookings::class);
        });

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(BookingsOfErasedContact::class);
            $participants->register(ServiceRemindersOfErasedContact::class);
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(BookingsOfMergedContact::class);
            $participants->register(ServiceRemindersOfMergedContact::class);
        });
    }

    private function registerPages(): void
    {
        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(
                new NavigationItem(
                    key: 'scheduling.calendar',
                    label: 'Calendar',
                    route: 'scheduling.calendar',
                    icon: 'calendar-days',
                    module: SchedulingModule::key(),
                    permission: Booking::VIEW_PERMISSION,
                    order: 18,
                ),
                new NavigationItem(
                    key: 'scheduling.dispatch',
                    label: 'Dispatch',
                    route: 'scheduling.dispatch',
                    icon: 'route',
                    module: SchedulingModule::key(),
                    permission: Booking::UPDATE_PERMISSION,
                    order: 18,
                ),
                new NavigationItem(
                    key: 'scheduling.my-jobs',
                    label: 'My jobs',
                    route: 'scheduling.my-jobs',
                    icon: 'calendar-check',
                    module: SchedulingModule::key(),
                    permission: Booking::COMPLETE_PERMISSION,
                    order: 19,
                ),
                new NavigationItem(
                    key: 'scheduling.service-reminders',
                    label: 'Service reminders',
                    route: 'scheduling.service-reminders.index',
                    icon: 'calendar-clock',
                    module: SchedulingModule::key(),
                    permission: ServiceReminder::UPDATE_PERMISSION,
                    order: 22,
                ),
                new NavigationItem(
                    key: 'scheduling.technicians',
                    label: 'Technicians',
                    route: 'scheduling.technicians.index',
                    icon: 'users',
                    module: SchedulingModule::key(),
                    permission: Technician::UPDATE_PERMISSION,
                    area: NavigationArea::Admin,
                    group: AdminGroup::Scheduling->value,
                    order: 60,
                ),
                new NavigationItem(
                    key: 'scheduling.vehicles',
                    label: 'Vehicles',
                    route: 'scheduling.vehicles.index',
                    icon: 'truck',
                    module: SchedulingModule::key(),
                    permission: Technician::UPDATE_PERMISSION,
                    area: NavigationArea::Admin,
                    group: AdminGroup::Scheduling->value,
                    order: 60,
                ),
            );
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: BusinessHoursSettings::group(), module: SchedulingModule::key(), label: 'Business hours', group: AdminGroup::Scheduling, order: 61,
                page: 'scheduling/admin/settings/hours', permission: self::SETTINGS_PERMISSION, settingsClass: BusinessHoursSettings::class,
                description: 'On which days, and from when to when, jobs can be booked.',
            ));
            $sections->add(new SettingsSection(
                key: BookingWindowsSettings::group(), module: SchedulingModule::key(), label: 'Booking windows', group: AdminGroup::Scheduling, order: 62,
                page: 'scheduling/admin/settings/windows', permission: self::SETTINGS_PERMISSION, settingsClass: BookingWindowsSettings::class,
                description: 'How long a booking window is, how many jobs fit in one, and the days you are closed.',
            ));
            $sections->add(new SettingsSection(
                key: TechnicianDigestSettings::group(), module: SchedulingModule::key(), label: 'Job list', group: AdminGroup::Scheduling, order: 63,
                page: 'scheduling/admin/settings/job-list', permission: self::SETTINGS_PERMISSION, settingsClass: TechnicianDigestSettings::class,
                description: 'The list of jobs technicians get on the day before.',
            ));
            $sections->add(new SettingsSection(
                key: JobSheetSettings::group(), module: SchedulingModule::key(), label: 'Job sheet', group: AdminGroup::Scheduling, order: 64,
                page: 'scheduling/admin/settings/job-sheet', permission: self::SETTINGS_PERMISSION, settingsClass: JobSheetSettings::class,
                description: 'The checklist of every job, and what technicians are asked for before a job is done.',
            ));
            $sections->add(new SettingsSection(
                key: ServiceRemindersSettings::group(), module: SchedulingModule::key(), label: 'Service reminders', group: AdminGroup::Scheduling, order: 65,
                page: 'scheduling/admin/settings/service-reminders', permission: self::SETTINGS_PERMISSION, settingsClass: ServiceRemindersSettings::class,
                description: 'When customers are reminded of their next service after a job.',
                props: fn (CustomFields $customFields): array => ['fields' => array_values($customFields->definitions(Deal::ALIAS)
                    ->filter(fn (CustomField $field): bool => $field->fieldType()->storage() === CustomFieldStorage::String)
                    ->map(fn (CustomField $field): array => ['value' => $field->key, 'label' => $field->label])
                    ->all())],
            ));
        });
    }

    private function registerCustomerMessages(): void
    {
        $this->callAfterResolving(MergeFieldProviderRegistry::class, function (MergeFieldProviderRegistry $fields): void {
            $fields->register(BookingMergeFields::class, ServiceMergeFields::class);
        });

        $this->callAfterResolving(TemplateRegistry::class, function (TemplateRegistry $templates): void {
            $labels = [
                'booking_confirmation' => 'Job booked',
                'booking_reminder_24h' => 'Job reminder, one day before',
                'booking_reminder_2h' => 'Job reminder, two hours before',
                'booking_rescheduled' => 'Job moved',
                'booking_cancelled' => 'Job cancelled',
                BookingView::ON_THE_WAY_TEMPLATE => 'Technician on the way',
            ];

            foreach ($labels as $key => $label) {
                $templates->register(new TemplateDefinition(
                    key: $key,
                    label: $label,
                    module: SchedulingModule::key(),
                    channels: [ChannelType::Email, ChannelType::Sms],
                    namespaces: ['brand', 'contact', 'deal', 'booking'],
                    subject: Booking::class,
                    records: fn (Booking $booking): array => ['contact' => $booking->contact, 'deal' => $booking->deal, 'booking' => $booking],
                ));
            }

            $templates->register(new TemplateDefinition(
                key: 'review_request',
                label: 'Review request',
                module: SchedulingModule::key(),
                channels: [ChannelType::Email],
                namespaces: ['brand', 'contact', 'deal', 'booking'],
                subject: Booking::class,
                records: fn (Booking $booking): array => ['contact' => $booking->contact, 'deal' => $booking->deal, 'booking' => $booking],
                isMarketing: true,
            ));

            $templates->register(new TemplateDefinition(
                key: SendServiceReminder::TEMPLATE,
                label: 'Service reminder',
                module: SchedulingModule::key(),
                channels: [ChannelType::Email],
                namespaces: ['brand', 'contact', 'service'],
                subject: ServiceReminder::class,
                records: fn (ServiceReminder $reminder): array => ['contact' => $reminder->contact, 'service' => new DueServices([$reminder])],
                isMarketing: true,
            ));
        });
    }

    private function registerAutomation(): void
    {
        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addTrigger(new BookingCreatedTrigger, new BookingRescheduledTrigger, new BookingCancelledTrigger, new JobCompletedTrigger, new TechnicianOnTheWayTrigger);
            $automation->addCondition(new BookingIsScheduled);
            $automation->addRecurringTrigger($this->app->make(NextDayJobsTrigger::class), $this->app->make(ServicesDueTrigger::class));
            $automation->addAction($this->app->make(SendNextDayJobsStep::class), $this->app->make(SendServiceRemindersStep::class), $this->app->make(PlanServiceCallsStep::class));
        });
    }

    /**
     * The permissions with their DES-0010 default grants: field technicians
     * see and complete their own jobs, agents book and change those of their
     * deals, managers their team's, accounts read all.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        $scoped = fn (string $name, string $label, string $description, array $scopes): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: 'Scheduling',
            scoped: true,
            defaultScopes: [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
                ...$scopes,
            ],
        );

        return [
            $scoped(Booking::VIEW_PERMISSION, 'View booked jobs', 'See the calendar and booked jobs with the customer and the address.', [
                DefaultRole::Agent->value => VisibilityScope::Own,
                DefaultRole::FieldTechnician->value => VisibilityScope::Own,
                DefaultRole::Accounts->value => VisibilityScope::All,
            ]),
            new PermissionDefinition(
                name: Booking::CREATE_PERMISSION,
                label: 'Book jobs',
                description: 'Book jobs for deals and see when technicians are busy.',
                group: 'Scheduling',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ),
            $scoped(Booking::UPDATE_PERMISSION, 'Change booked jobs', 'Move and cancel jobs and change their address and notes.', [
                DefaultRole::Agent->value => VisibilityScope::Own,
            ]),
            $scoped(Booking::COMPLETE_PERMISSION, 'Complete jobs', 'Set off for booked jobs and mark them done.', [
                DefaultRole::FieldTechnician->value => VisibilityScope::Own,
            ]),
            new PermissionDefinition(
                name: Technician::UPDATE_PERMISSION,
                label: 'Manage technicians',
                description: 'Choose who can be booked, enter when they are away, and manage the vehicles.',
                group: 'Scheduling',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value],
            ),
            new PermissionDefinition(
                name: self::SETTINGS_PERMISSION,
                label: 'Change scheduling settings',
                description: 'Change business hours, booking windows, closed days and the job list.',
                group: 'Scheduling',
                defaultRoles: [DefaultRole::Admin->value],
            ),
        ];
    }
}
