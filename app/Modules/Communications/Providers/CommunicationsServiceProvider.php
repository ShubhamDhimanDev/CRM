<?php

namespace App\Modules\Communications\Providers;

use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Communications\Access\BouncedEmailPanel;
use App\Modules\Communications\Access\ChatsOfErasedContact;
use App\Modules\Communications\Access\ChatsOfMergedContact;
use App\Modules\Communications\Access\ConsentInContactImport;
use App\Modules\Communications\Access\ContactChatsPanel;
use App\Modules\Communications\Access\ContactConsentFilter;
use App\Modules\Communications\Access\ContactMarketingPanel;
use App\Modules\Communications\Access\ContactsWithChats;
use App\Modules\Communications\Access\ContactsWithEmails;
use App\Modules\Communications\Access\ContactsWithMessages;
use App\Modules\Communications\Access\EmailsOfErasedContact;
use App\Modules\Communications\Access\EmailsOfMergedContact;
use App\Modules\Communications\Access\MessagesOfErasedContact;
use App\Modules\Communications\Access\MessagesOfMergedContact;
use App\Modules\Communications\Actions\AllowEmailAgain;
use App\Modules\Communications\Actions\AllowMarketing;
use App\Modules\Communications\Actions\ChatTimeline;
use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Actions\EmailTimeline;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Communications\Actions\ReceiveCustomerText;
use App\Modules\Communications\Actions\RecordEmailBounce;
use App\Modules\Communications\Actions\RecordMarketingConsent;
use App\Modules\Communications\Actions\RecordMessageDelivery;
use App\Modules\Communications\Actions\RecordMessageOpened;
use App\Modules\Communications\Actions\RecordSpamComplaint;
use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Actions\WithdrawMarketingConsent;
use App\Modules\Communications\Automation\ContactReachable;
use App\Modules\Communications\Automation\CustomerHasNotAnswered;
use App\Modules\Communications\Automation\MarketingAllowed;
use App\Modules\Communications\Automation\ReviewCanBeAsked;
use App\Modules\Communications\Automation\SendCustomerMessageStep;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Console\Commands\SendCampaignsCommand;
use App\Modules\Communications\Console\Commands\SyncMailboxesCommand;
use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Database\PackSeeders\TemplatesSeeder;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Listeners\NotifyChatMessage;
use App\Modules\Communications\Listeners\NotifyMailboxDisconnected;
use App\Modules\Communications\Mail\EmailServiceTransport;
use App\Modules\Communications\MergeFields\BrandMergeFields;
use App\Modules\Communications\MergeFields\ContactMergeFields;
use App\Modules\Communications\Models\BouncedAddress;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Models\ConsentRecord;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailCampaign;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Communications\Models\MarketingOptOut;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Communications\Notifications\StaffSmsChannel;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactImportExtensions;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Contracts\ContactPanelRegistry;
use App\Modules\Contacts\Queries\ContactList;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTraceErasers;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Mail\MailManager;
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

        $this->loadRoutesFrom(__DIR__.'/../routes/links.php');

        config(['mail.mailers.'.EmailServiceTransport::MAILER => ['transport' => EmailServiceTransport::MAILER]]);
        $this->callAfterResolving('mail.manager', function (MailManager $mail): void {
            $mail->extend(EmailServiceTransport::MAILER, fn (): EmailServiceTransport => $this->app->make(EmailServiceTransport::class));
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
            ), new NavigationItem(
                key: 'communications.campaigns',
                label: __('Campaigns'),
                route: 'communications.campaigns.index',
                icon: 'megaphone',
                module: CommunicationsModule::key(),
                permission: EmailCampaign::PERMISSION,
                area: NavigationArea::Admin,
                group: AdminGroup::Communications->value,
                order: 13,
            ), new NavigationItem(
                key: 'communications.chats',
                label: __('Chats'),
                route: 'communications.chats.index',
                icon: 'message-square',
                module: CommunicationsModule::key(),
                permission: Chat::PERMISSION,
                order: 17,
            ));
        });

        $this->callAfterResolving(TemplateRegistry::class, function (TemplateRegistry $templates): void {
            $templates->register(new TemplateDefinition(
                key: EmailCampaign::TEMPLATE,
                label: 'Campaign',
                module: CommunicationsModule::key(),
                channels: [ChannelType::Email, ChannelType::Sms],
                namespaces: ['brand', 'contact'],
                subject: EmailCampaign::class,
                // `SendCustomerMessage` adds the contact, who differs with each email.
                records: fn (EmailCampaign $campaign): array => [],
                isMarketing: true,
                isInLibrary: false,
            ));
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->contribute(ContactList::KEY, $this->app->make(ContactConsentFilter::class)->contribution());
        });

        $this->callAfterResolving(ContactImportExtensions::class, function (ContactImportExtensions $extensions): void {
            $extensions->register(ConsentInContactImport::class);
        });

        Relation::enforceMorphMap([
            MessageTemplate::ALIAS => MessageTemplate::class,
            CustomerMessage::ALIAS => CustomerMessage::class,
            Mailbox::ALIAS => Mailbox::class,
            EmailThread::ALIAS => EmailThread::class,
            Email::ALIAS => Email::class,
            MarketingOptOut::ALIAS => MarketingOptOut::class,
            ConsentRecord::ALIAS => ConsentRecord::class,
            EmailCampaign::ALIAS => EmailCampaign::class,
            Chat::ALIAS => Chat::class,
            ChatMessage::ALIAS => ChatMessage::class,
            BouncedAddress::ALIAS => BouncedAddress::class,
        ]);

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: NotifyMailboxDisconnected::TYPE,
                label: 'Mailbox disconnected',
                description: 'When the CRM can no longer read and send emails with your mailbox.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: ReceiveCustomerText::NOTIFICATION,
                label: 'SMS from a customer',
                description: 'When a customer of yours sends an SMS to the business number.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail, NotificationChannel::Push],
            ), new NotificationType(
                key: RecordEmailBounce::NOTIFICATION,
                label: 'Email came back',
                description: 'When an email to a customer of yours does not arrive. Needs a connected email service.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: NotifyChatMessage::TYPE,
                label: 'New chat message',
                description: 'When a customer you look after writes in WhatsApp or Messenger, once until the chat is read.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Push],
            ));
        });

        $this->callAfterResolving(NotificationChannelRegistry::class, function (NotificationChannelRegistry $channels): void {
            $channels->register(NotificationChannel::Sms, StaffSmsChannel::class, fn (): bool => $this->app->make(MessageChannels::class)->has(ChannelType::Sms));
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('communications:sync-mailboxes')->everyTwoMinutes()->withoutOverlapping()->onOneServer();
            // The lock of a run that was killed goes after ten minutes.
            $schedule->command('communications:send-campaigns')->everyMinute()->withoutOverlapping(10)->onOneServer();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([SyncMailboxesCommand::class, SendCampaignsCommand::class]);
        }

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
                new TimelineEntryType(RecordMessageOpened::EMAIL_OPENED, __('Email opened'), 'mail-open'),
                new TimelineEntryType(RecordMessageDelivery::EMAIL_DELIVERED, __('Email delivered'), 'mail-check'),
                new TimelineEntryType(RecordSpamComplaint::COMPLAINED, __('Marked as spam'), 'mail-x'),
                new TimelineEntryType(AllowEmailAgain::ALLOWED, __('Emails allowed again'), 'mail-check'),
                new TimelineEntryType(OptOutOfMarketing::UNSUBSCRIBED, __('Unsubscribed'), 'mail-x'),
                new TimelineEntryType(AllowMarketing::SUBSCRIBED, __('Follow-up messages on'), 'mail-check'),
                new TimelineEntryType(RecordMarketingConsent::AGREED, __('Agreed to marketing'), 'mail-check'),
                new TimelineEntryType(WithdrawMarketingConsent::WITHDRAWN, __('Marketing off'), 'mail-x'),
                new TimelineEntryType(EmailTimeline::RECEIVED, __('Email received'), 'inbox'),
                new TimelineEntryType(SendCustomerMessage::SMS_SENT, __('SMS sent'), 'message-square', countsAsContact: true),
                new TimelineEntryType(ReceiveCustomerText::RECEIVED, __('SMS received'), 'message-square'),
                new TimelineEntryType(SendCustomerMessage::SMS_NOT_SENT, __('SMS not sent'), 'circle-x'),
                new TimelineEntryType(ChatTimeline::RECEIVED, __('Chat message received'), 'message-square'),
                new TimelineEntryType(ChatTimeline::SENT, __('Chat message sent'), 'message-square', countsAsContact: true),
                new TimelineEntryType(ChatTimeline::NOT_SENT, __('Chat message not sent'), 'circle-x'),
            );
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addCondition(
                $this->app->make(ContactReachable::class),
                $this->app->make(MarketingAllowed::class),
                $this->app->make(CustomerHasNotAnswered::class),
                $this->app->make(ReviewCanBeAsked::class),
            );
            $automation->addAction($this->app->make(SendCustomerMessageStep::class));
        });

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(MessagesOfErasedContact::class);
            $participants->register(EmailsOfErasedContact::class);
            $participants->register(ChatsOfErasedContact::class);
        });

        $this->callAfterResolving(RecordTraceErasers::class, function (RecordTraceErasers $erasers): void {
            $erasers->register(EmailsOfErasedContact::class);
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(MessagesOfMergedContact::class);
            $participants->register(EmailsOfMergedContact::class);
            $participants->register(ChatsOfMergedContact::class);
        });

        $this->callAfterResolving(ContactDeletionGuards::class, function (ContactDeletionGuards $guards): void {
            $guards->register(ContactsWithMessages::class);
            $guards->register(ContactsWithEmails::class);
            $guards->register(ContactsWithChats::class);
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->register(TemplatesSeeder::class);
            $sections->registerSettingsGroups(FollowUpSettings::class);
        });

        $this->callAfterResolving(ContactPanelRegistry::class, function (ContactPanelRegistry $panels): void {
            $panels->register($this->app->make(ContactMarketingPanel::class)->panel(), $this->app->make(ContactChatsPanel::class)->panel(), $this->app->make(BouncedEmailPanel::class)->panel());
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: FollowUpSettings::group(), module: CommunicationsModule::key(), label: 'Reviews and tracking', group: AdminGroup::Communications, order: 20,
                page: 'communications/admin/settings/follow-up', permission: 'communications.settings.update', settingsClass: FollowUpSettings::class,
                description: 'Where customers write a review, whether the CRM notes that an email was opened, and how fast campaigns go out.',
            ));
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(new PermissionDefinition(
                name: SaveMessageTemplate::PERMISSION,
                label: 'Manage message templates',
                description: 'Change the texts of the emails and SMS messages sent to customers, and switch them on or off.',
                group: 'Communications',
                defaultRoles: [DefaultRole::Admin->value],
            ), new PermissionDefinition(
                name: EmailCampaign::PERMISSION,
                label: 'Send campaigns',
                description: 'Write one email or SMS to many customers and send it to those who agreed to it.',
                group: 'Communications',
                defaultRoles: [DefaultRole::Admin->value],
            ), new PermissionDefinition(
                name: 'communications.settings.update',
                label: 'Change the review link, tracking and campaign pace',
                description: 'Set where customers write a review, whether opened emails are noted and how fast campaigns go out.',
                group: 'Communications',
                defaultRoles: [DefaultRole::Admin->value],
            ), new PermissionDefinition(
                name: Chat::PERMISSION,
                label: 'Read and answer chats',
                description: 'Read the WhatsApp and Messenger chats of the contacts they can see, and answer them.',
                group: 'Communications',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ), new PermissionDefinition(
                name: ConnectMailbox::PERMISSION,
                label: 'Connect their mailbox',
                description: 'Connect the own mailbox, and write emails to customers from it.',
                group: 'Communications',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ));
        });
    }
}
