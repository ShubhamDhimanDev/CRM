<?php

namespace App\Modules\Leads\Providers;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Queries\ChatsOfContact;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Leads\Access\LeadsOfErasedContact;
use App\Modules\Leads\Actions\AlertHighScore;
use App\Modules\Leads\Actions\CaptureLead;
use App\Modules\Leads\Actions\EscalateLead;
use App\Modules\Leads\Actions\LeadImporter;
use App\Modules\Leads\Automation\EnteredStageByWork;
use App\Modules\Leads\Automation\EscalateResponseStep;
use App\Modules\Leads\Automation\LeadCapturedTrigger;
use App\Modules\Leads\Automation\LeadChannelIs;
use App\Modules\Leads\Automation\LeadSentByCustomer;
use App\Modules\Leads\Automation\SendSequenceEmailStep;
use App\Modules\Leads\Console\Commands\RetryLeadSubmissionsCommand;
use App\Modules\Leads\Console\Commands\TakeInUnfinishedFormsCommand;
use App\Modules\Leads\Data\Settings\ConversionSettings;
use App\Modules\Leads\Data\Settings\LeadAssignmentSettings;
use App\Modules\Leads\Data\Settings\LeadCaptureSettings;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Data\Settings\LeadEscalationSettings;
use App\Modules\Leads\Data\Settings\LeadScoringSettings;
use App\Modules\Leads\Database\PackSeeders\ChannelRulesSeeder;
use App\Modules\Leads\Database\PackSeeders\LeadSourcesSeeder;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Jobs\RefreshLeadScores;
use App\Modules\Leads\LeadsModule;
use App\Modules\Leads\Listeners\NotifyNewLeadOwner;
use App\Modules\Leads\MergeFields\DealMergeFields;
use App\Modules\Leads\MergeFields\LeadMergeFields;
use App\Modules\Leads\Models\AssignmentRule;
use App\Modules\Leads\Models\ChannelRule;
use App\Modules\Leads\Models\EmailSequence;
use App\Modules\Leads\Models\EmailSequenceEmail;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadScore;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Leads\Queries\AttributionForDeal;
use App\Modules\Leads\Queries\ConversionOverview;
use App\Modules\Leads\Queries\DealAttributionList;
use App\Modules\Leads\Queries\DealScoreList;
use App\Modules\Leads\Queries\NewLeads;
use App\Modules\Leads\Queries\ProductsForDeal;
use App\Modules\Leads\Queries\ScoreForDeal;
use App\Modules\Leads\Queries\ScoringChoices;
use App\Modules\Leads\Queries\SubmissionList;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Data\DealPanel;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Queries\DealList;
use App\Modules\Platform\Contracts\DashboardRegistry;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\DashboardSection;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class LeadsServiceProvider extends ServiceProvider
{
    /**
     * Form posts accepted per minute from one address, over all forms.
     */
    private const int POSTS_PER_VISITOR = 20;

    /**
     * Form posts accepted per minute for one form.
     */
    private const int POSTS_PER_FORM = 200;

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(LeadsOfErasedContact::class);
        });

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        $this->loadRoutesFrom(__DIR__.'/../routes/capture.php');

        // Per visitor first, so one of them cannot use up a form's share.
        RateLimiter::for('leads-capture', fn (Request $request): array => [
            Limit::perMinute(self::POSTS_PER_VISITOR)->by('ip|'.$request->ip())->response($this->tooManyPosts(...)),
            Limit::perMinute(self::POSTS_PER_FORM)->by('form|'.$this->formKey($request))->response($this->tooManyPosts(...)),
        ]);

        Relation::enforceMorphMap([
            LeadSource::ALIAS => LeadSource::class,
            LeadSubmission::ALIAS => LeadSubmission::class,
            ChannelRule::ALIAS => ChannelRule::class,
            ServiceArea::ALIAS => ServiceArea::class,
            AssignmentRule::ALIAS => AssignmentRule::class,
            EmailSequence::ALIAS => EmailSequence::class,
            EmailSequenceEmail::ALIAS => EmailSequenceEmail::class,
        ]);

        // Pipelines does not know Leads, so Leads adds the relations its list
        // columns and filters read.
        Deal::resolveRelationUsing(DealAttributionList::RELATION, fn (Deal $deal): HasOne => $deal->hasOne(LeadAttribution::class, 'deal_id'));
        Deal::resolveRelationUsing(DealScoreList::RELATION, fn (Deal $deal): HasOne => $deal->hasOne(LeadScore::class, 'deal_id'));

        $this->callAfterResolving(DashboardRegistry::class, function (DashboardRegistry $dashboard): void {
            $dashboard->register(new DashboardSection(
                key: 'leads.new',
                label: __('New leads'),
                module: LeadsModule::key(),
                component: 'leads/new-leads',
                props: fn (User $user): array => app(NewLeads::class)->handle($user),
                order: 1,
                permission: Deal::VIEW_PERMISSION,
            ));
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: NotifyNewLeadOwner::TYPE,
                label: 'New lead assigned to me',
                description: 'When a new lead comes in and is given to you.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail, NotificationChannel::Push],
            ), new NotificationType(
                key: EscalateLead::TYPE,
                label: 'Lead not contacted in time',
                description: 'When nobody contacted a new lead of a team you manage in time.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail, NotificationChannel::Push],
            ), new NotificationType(
                key: AlertHighScore::TYPE,
                label: 'Lead with a high score',
                description: 'When a lead of a team you manage gets a high score, such as Hot.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push, NotificationChannel::Sms],
                defaults: [NotificationChannel::Mail, NotificationChannel::Push, NotificationChannel::Sms],
            ));
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addTrigger(new LeadCapturedTrigger);
            $automation->addCondition(new LeadSentByCustomer, new LeadChannelIs, new EnteredStageByWork);
            $automation->addAction($this->app->make(EscalateResponseStep::class), $this->app->make(SendSequenceEmailStep::class));
            $automation->manageRules(EmailSequence::RULE_PREFIX);
        });

        $this->callAfterResolving(TemplateRegistry::class, function (TemplateRegistry $templates): void {
            $templates->register(new TemplateDefinition(
                key: 'lead_acknowledgement',
                label: 'Enquiry received',
                module: LeadsModule::key(),
                channels: [ChannelType::Email, ChannelType::Sms],
                namespaces: ['brand', 'contact', 'deal', 'lead'],
                subject: Deal::class,
                records: fn (Deal $deal): array => ['contact' => $deal->contact, 'deal' => $deal, 'lead' => $deal],
            ), new TemplateDefinition(
                key: 'win_back',
                label: 'Win back a lost deal',
                module: LeadsModule::key(),
                channels: [ChannelType::Email],
                namespaces: ['brand', 'contact', 'deal'],
                subject: Deal::class,
                records: fn (Deal $deal): array => ['contact' => $deal->contact, 'deal' => $deal],
                isMarketing: true,
            ), new TemplateDefinition(
                key: SendSequenceEmailStep::TEMPLATE,
                label: 'Email of a sequence',
                module: LeadsModule::key(),
                channels: [ChannelType::Email],
                namespaces: ['brand', 'contact', 'deal', 'lead'],
                subject: Deal::class,
                records: fn (Deal $deal): array => ['contact' => $deal->contact, 'deal' => $deal, 'lead' => $deal],
                isMarketing: true,
                isInLibrary: false,
            ));
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: LeadCaptureSettings::group(), module: LeadsModule::key(), label: 'Repeat leads', group: AdminGroup::Leads, order: 51,
                page: 'leads/admin/settings/capture', permission: 'leads.settings.update', settingsClass: LeadCaptureSettings::class,
                description: 'What happens when somebody writes again, and the source of leads entered by hand.',
                props: fn (): array => ['manualSources' => LeadSource::query()
                    ->where('type', SourceType::Manual)
                    ->whereNull('archived_at')
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (LeadSource $source): array => ['value' => (string) $source->id, 'label' => $source->name])
                    ->values()
                    ->all()],
            ));
            $sections->add(new SettingsSection(
                key: LeadChannelsSettings::group(), module: LeadsModule::key(), label: 'Channels', group: AdminGroup::Leads, order: 52,
                page: 'leads/admin/settings/channels', permission: 'leads.settings.update', settingsClass: LeadChannelsSettings::class,
                description: 'The channels leads are sorted into. The channel rules decide which lead gets which.',
                props: fn (): array => ['fixedChannel' => LeadChannelsSettings::OTHER],
            ));
            $sections->add(new SettingsSection(
                key: LeadEscalationSettings::group(), module: LeadsModule::key(), label: 'Lead response', group: AdminGroup::Leads, order: 53,
                page: 'leads/admin/settings/escalation', permission: 'leads.settings.update', settingsClass: LeadEscalationSettings::class,
                description: 'What happens when nobody contacts a new lead in time.',
            ));
            $sections->add(new SettingsSection(
                key: LeadScoringSettings::group(), module: LeadsModule::key(), label: 'Lead scoring', group: AdminGroup::Leads, order: 54,
                page: 'leads/admin/settings/scoring', permission: 'leads.settings.update', settingsClass: LeadScoringSettings::class,
                description: 'What makes a lead promising, and when the managers are told.',
                props: fn (): array => ['choices' => app(ScoringChoices::class)->handle()],
            ));
            $sections->add(new SettingsSection(
                key: ConversionSettings::group(), module: LeadsModule::key(), label: 'Conversion events', group: AdminGroup::Leads, order: 58,
                page: 'leads/admin/settings/conversions', permission: 'leads.conversions.update', settingsClass: ConversionSettings::class,
                description: 'Whether Meta is told which leads from its ads became customers. This sends customer data to Meta.',
                props: fn (): array => ['overview' => app(ConversionOverview::class)->handle()],
            ));
        });

        $this->callAfterResolving(MergeFieldProviderRegistry::class, function (MergeFieldProviderRegistry $fields): void {
            $fields->register(DealMergeFields::class, LeadMergeFields::class);
        });

        $this->callAfterResolving(ImporterRegistry::class, function (ImporterRegistry $importers): void {
            $importers->register(LeadImporter::class);
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(SubmissionList::class)->definition());
            $lists->contribute(DealList::KEY, $this->app->make(DealAttributionList::class)->contribution());
            $lists->contribute(DealList::KEY, $this->app->make(DealScoreList::class)->contribution());
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(
                new NavigationItem(
                    key: 'leads.sources',
                    label: __('Lead sources'),
                    route: 'leads.sources.index',
                    icon: 'globe',
                    module: LeadsModule::key(),
                    permission: 'leads.source.update',
                    area: NavigationArea::Admin,
                    group: AdminGroup::Leads->value,
                    order: 40,
                ),
                new NavigationItem(
                    key: 'leads.channel-rules',
                    label: __('Channel rules'),
                    route: 'leads.channel-rules.index',
                    icon: 'route',
                    module: LeadsModule::key(),
                    permission: 'leads.channel_rule.update',
                    area: NavigationArea::Admin,
                    group: AdminGroup::Leads->value,
                    order: 45,
                ),
                new NavigationItem(
                    key: 'leads.service-areas',
                    label: __('Service areas'),
                    route: 'leads.service-areas.index',
                    icon: 'map-pin',
                    module: LeadsModule::key(),
                    permission: 'leads.service_area.update',
                    area: NavigationArea::Admin,
                    group: AdminGroup::Leads->value,
                    order: 50,
                ),
                new NavigationItem(
                    key: 'leads.assignment-rules',
                    label: __('Assignment rules'),
                    route: 'leads.assignment-rules.index',
                    icon: 'user-check',
                    module: LeadsModule::key(),
                    permission: 'leads.assignment_rule.update',
                    area: NavigationArea::Admin,
                    group: AdminGroup::Leads->value,
                    order: 52,
                ),
                new NavigationItem(
                    key: 'leads.submissions',
                    label: __('Inbound log'),
                    route: 'leads.submissions.index',
                    icon: 'inbox',
                    module: LeadsModule::key(),
                    permission: SubmissionList::VIEW_PERMISSION,
                    area: NavigationArea::Admin,
                    group: AdminGroup::Leads->value,
                    order: 55,
                ),
                new NavigationItem(
                    key: 'leads.email-sequences',
                    label: __('Email sequences'),
                    route: 'leads.email-sequences.index',
                    icon: 'mails',
                    module: LeadsModule::key(),
                    permission: EmailSequence::PERMISSION,
                    area: NavigationArea::Admin,
                    group: AdminGroup::Communications->value,
                    order: 20,
                ),
            );
        });

        $this->callAfterResolving(DealPanelRegistry::class, function (DealPanelRegistry $panels): void {
            $panels->register(new DealPanel(
                key: 'leads.score',
                label: __('Lead score'),
                module: LeadsModule::key(),
                component: 'leads/deal-score',
                props: fn (Deal $deal): ?array => app(ScoreForDeal::class)->handle($deal),
                order: 5,
            ), new DealPanel(
                key: 'leads.attribution',
                label: __('Attribution'),
                module: LeadsModule::key(),
                component: 'leads/deal-attribution',
                props: fn (Deal $deal): ?array => app(AttributionForDeal::class)->handle($deal),
                order: 10,
            ), new DealPanel(
                key: 'leads.products',
                label: __('Asked about'),
                module: LeadsModule::key(),
                component: 'leads/deal-products',
                props: fn (Deal $deal, User $user): ?array => app(ProductsForDeal::class)->handle($deal, $user),
                order: 4,
            ), new DealPanel(
                // Communications does not know deals, so Leads shows its chats there.
                key: 'leads.chats',
                label: __('Chats'),
                module: LeadsModule::key(),
                component: 'communications/chats',
                props: fn (Deal $deal, User $user): ?array => $user->can('view', $deal->contact) ? app(ChatsOfContact::class)->panel($deal->contact_id) : null,
                order: 2,
                permission: Chat::PERMISSION,
            ));
        });

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(CaptureLead::CAPTURED, __('Lead captured'), 'inbox', component: 'leads/captured'),
                new TimelineEntryType(CaptureLead::RESUBMITTED, __('Another enquiry'), 'inbox', component: 'leads/captured'),
                new TimelineEntryType(CaptureLead::UNFINISHED, __('Form not finished'), 'inbox', component: 'leads/captured'),
                new TimelineEntryType(EscalateLead::TYPE, __('Not contacted in time'), 'clock-alert'),
            );
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->register(LeadSourcesSeeder::class);
            $sections->register(ChannelRulesSeeder::class);
            $sections->registerSettingsGroups(LeadCaptureSettings::class, LeadChannelsSettings::class, LeadAssignmentSettings::class, LeadEscalationSettings::class, LeadScoringSettings::class, ConversionSettings::class);
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [LeadSubmission::class]])->dailyAt('03:00')->onOneServer();
            $schedule->command('leads:submissions:retry', ['--waiting'])->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
            $schedule->command('leads:unfinished')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
            $schedule->job(new RefreshLeadScores)->dailyAt('03:40')->onOneServer();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RetryLeadSubmissionsCommand::class, TakeInUnfinishedFormsCommand::class]);
        }

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(LeadsModule::class);
        });
    }

    /**
     * Over a limit: nothing is stored, and one line per form and minute is
     * logged (DES-0007 "Lead capture").
     *
     * @param  array<string, mixed>  $headers
     */
    private function tooManyPosts(Request $request, array $headers): JsonResponse
    {
        $form = substr($this->formKey($request), 0, 8);

        RateLimiter::attempt("leads:capture-limited:{$form}", 1, function () use ($request, $form): void {
            Log::warning('Form posts over the rate limit refused.', ['form' => $form, 'ip' => $request->ip()]);
        });

        return response()->json(
            ['message' => __('Too many messages in a short time. Please try again in a minute.')],
            429,
            [...$headers, 'Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'no-store'],
        );
    }

    private function formKey(Request $request): string
    {
        $publicKey = $request->route('publicKey');

        return is_string($publicKey) ? $publicKey : '';
    }

    /**
     * The permissions of the Leads configuration (DES-0007), for admins.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        return [
            new PermissionDefinition(
                name: 'leads.source.update',
                label: 'Manage lead sources',
                description: 'Add website forms, map their fields, change their options and key, and switch sources on or off.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: SubmissionList::VIEW_PERMISSION,
                label: 'View the inbound log',
                description: 'See everything that came in through forms and other sources, with what became of it.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'leads.channel_rule.update',
                label: 'Manage channel rules',
                description: 'Add, change, order and switch off the rules that work out a lead\'s channel.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'leads.service_area.update',
                label: 'Manage service areas',
                description: 'Add, change and archive the areas the business serves.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'leads.assignment_rule.update',
                label: 'Manage assignment rules',
                description: 'Add, change, order and archive the rules that give new leads an owner.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: EmailSequence::PERMISSION,
                label: 'Manage email sequences',
                description: 'Write the emails customers get while their deal stays in a stage, and switch them on or off.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'leads.settings.update',
                label: 'Change lead settings',
                description: 'Change the channels, how repeat leads are handled, how leads are scored and what happens when nobody contacts a new lead in time.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'leads.conversions.update',
                label: 'Send conversion events to ad platforms',
                description: 'Decide whether details of customers from ads are sent to Meta, and which stages count as qualified.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: LeadImporter::PERMISSION,
                label: 'Import leads',
                description: 'Add leads from a CSV file.',
                group: 'Leads',
                defaultRoles: [DefaultRole::Admin->value],
            ),
        ];
    }
}
