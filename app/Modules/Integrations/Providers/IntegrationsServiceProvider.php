<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Accounting\Contracts\AccountingSystem;
use App\Modules\Activities\Contracts\TelephonyProvider;
use App\Modules\Ai\Contracts\TextModel;
use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Contracts\ChatProvider;
use App\Modules\Communications\Contracts\EmailService;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Contracts\MessageChannel;
use App\Modules\Integrations\Adapters\Anthropic\AnthropicApi;
use App\Modules\Integrations\Adapters\Anthropic\AnthropicConnectionChecker;
use App\Modules\Integrations\Adapters\Anthropic\AnthropicTextModel;
use App\Modules\Integrations\Adapters\Captcha\RecaptchaCaptcha;
use App\Modules\Integrations\Adapters\Captcha\TurnstileCaptcha;
use App\Modules\Integrations\Adapters\Google\GmailMailbox;
use App\Modules\Integrations\Adapters\Google\GoogleApi;
use App\Modules\Integrations\Adapters\Google\GoogleConnectionChecker;
use App\Modules\Integrations\Adapters\Google\GoogleWorkspaceOAuth;
use App\Modules\Integrations\Adapters\GoogleAds\GoogleAdsLeadForms;
use App\Modules\Integrations\Adapters\GoogleAds\GoogleAdsWebhookHandler;
use App\Modules\Integrations\Adapters\GoogleMaps\GoogleMaps;
use App\Modules\Integrations\Adapters\GoogleMaps\GoogleMapsConnectionChecker;
use App\Modules\Integrations\Adapters\Messenger\MessengerChats;
use App\Modules\Integrations\Adapters\Messenger\MessengerConnectionChecker;
use App\Modules\Integrations\Adapters\Messenger\MessengerWebhookHandler;
use App\Modules\Integrations\Adapters\Meta\MetaConnectionChecker;
use App\Modules\Integrations\Adapters\Meta\MetaConversions;
use App\Modules\Integrations\Adapters\Meta\MetaConversionsChecker;
use App\Modules\Integrations\Adapters\Meta\MetaGraph;
use App\Modules\Integrations\Adapters\Meta\MetaLeadSource;
use App\Modules\Integrations\Adapters\Meta\MetaOAuth;
use App\Modules\Integrations\Adapters\Meta\MetaWebhookHandler;
use App\Modules\Integrations\Adapters\Postmark\PostmarkApi;
use App\Modules\Integrations\Adapters\Postmark\PostmarkConnectionChecker;
use App\Modules\Integrations\Adapters\Postmark\PostmarkEmails;
use App\Modules\Integrations\Adapters\Postmark\PostmarkWebhookHandler;
use App\Modules\Integrations\Adapters\S3\S3Backups;
use App\Modules\Integrations\Adapters\S3\S3ConnectionChecker;
use App\Modules\Integrations\Adapters\Stripe\StripeApi;
use App\Modules\Integrations\Adapters\Stripe\StripeCardReaders;
use App\Modules\Integrations\Adapters\Stripe\StripeConnectionChecker;
use App\Modules\Integrations\Adapters\Stripe\StripePaymentGateway;
use App\Modules\Integrations\Adapters\Stripe\StripeWebhookHandler;
use App\Modules\Integrations\Adapters\Twilio\TwilioApi;
use App\Modules\Integrations\Adapters\Twilio\TwilioCalls;
use App\Modules\Integrations\Adapters\Twilio\TwilioConnectionChecker;
use App\Modules\Integrations\Adapters\Twilio\TwilioSms;
use App\Modules\Integrations\Adapters\Twilio\TwilioWebhookHandler;
use App\Modules\Integrations\Adapters\WhatsApp\WhatsAppChats;
use App\Modules\Integrations\Adapters\WhatsApp\WhatsAppConnectionChecker;
use App\Modules\Integrations\Adapters\WhatsApp\WhatsAppWebhookHandler;
use App\Modules\Integrations\Adapters\Xero\XeroAccounting;
use App\Modules\Integrations\Adapters\Xero\XeroApi;
use App\Modules\Integrations\Adapters\Xero\XeroConnectionChecker;
use App\Modules\Integrations\Adapters\Xero\XeroOAuth;
use App\Modules\Integrations\Console\Commands\ReplayWebhooksCommand;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Enums\AuthType;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Integrations\Jobs\ProviderJob;
use App\Modules\Integrations\Jobs\QueueConnectionHealthChecks;
use App\Modules\Integrations\Listeners\NotifyConnectionProblem;
use App\Modules\Integrations\Listeners\NotifyWebhookFailed;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Policies\IntegrationConnectionPolicy;
use App\Modules\Leads\Contracts\AdConversions;
use App\Modules\Leads\Contracts\AdLeadSource;
use App\Modules\Leads\Contracts\CaptchaVerifier;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Payments\Contracts\CardReaderGateway;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Platform\Contracts\BackupStorage;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Scheduling\Contracts\MapProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class IntegrationsServiceProvider extends ServiceProvider
{
    /**
     * Register services: the provider registry adapters register with.
     */
    public function register(): void
    {
        $this->app->singleton(ProviderRegistry::class);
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
        $this->loadRoutesFrom(__DIR__.'/../routes/webhooks.php');

        /*
         * Per sender too, so forged calls cannot use up a provider's share.
         */
        RateLimiter::for('webhooks', function (Request $request): Limit {
            $provider = $request->route('provider');

            return Limit::perMinute(600)->by((is_string($provider) ? $provider : '').'|'.$request->ip());
        });
        RateLimiter::for(ProviderJob::RATE_LIMITER, fn (ProviderJob $job): Limit => Limit::perMinute(ProviderJob::REQUESTS_PER_MINUTE)->by((string) $job->connectionId));

        Relation::enforceMorphMap([
            'integrations.app' => IntegrationApp::class,
            'integrations.connection' => IntegrationConnection::class,
            'integrations.webhook_call' => WebhookCall::class,
        ]);

        Gate::policy(IntegrationConnection::class, IntegrationConnectionPolicy::class);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(IntegrationsModule::class);
        });

        $this->callAfterResolving(ProviderRegistry::class, function (ProviderRegistry $providers): void {
            $providers->register(...$this->captchaProviders(), ...$this->adPlatforms(), ...$this->paymentGateways(), ...$this->mailboxes(), ...$this->emailServices(), ...$this->phoneServices(), ...$this->messagingApps(), ...$this->accountingSystems(), ...$this->backupStorage(), ...$this->maps(), ...$this->aiServices());
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(
                new NotificationType(
                    key: NotifyConnectionProblem::TYPE,
                    label: 'Connection problem',
                    description: 'When a connected service stops working or no longer accepts its keys.',
                    channels: [NotificationChannel::Database, NotificationChannel::Mail],
                    defaults: [NotificationChannel::Mail],
                ),
                new NotificationType(
                    key: NotifyWebhookFailed::TYPE,
                    label: 'Incoming data not processed',
                    description: 'When data sent by a connected service cannot be processed after its last try.',
                    channels: [NotificationChannel::Database, NotificationChannel::Mail],
                    defaults: [NotificationChannel::Mail],
                ),
            );
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'integrations.connections',
                label: 'Connections',
                route: 'integrations.connections.index',
                icon: 'plug',
                module: IntegrationsModule::key(),
                permission: 'integrations.connection.view',
                area: NavigationArea::Admin,
                group: AdminGroup::Integrations->value,
                order: 10,
            ));
        });

        /*
         * Secrets typed into a connect or edit form are never flashed back
         * to the session when validation fails (DES-0004 "Secrets handling").
         */
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->dontFlash('credentials');
            }
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new QueueConnectionHealthChecks, QueueName::Integrations->value)
                ->hourly()
                ->name('integrations:health-checks')
                ->onOneServer();
            $schedule->command('model:prune', ['--model' => [WebhookCall::class]])->dailyAt('03:00')->onOneServer();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ReplayWebhooksCommand::class]);
        }

        /*
         * Providers and extensions register providers when the registry is
         * first resolved; resolving it once every provider has booted tags
         * every adapter in every process, so consumers find them with
         * `app()->tagged(Contract::class)`.
         */
        $this->app->booted(function (): void {
            $this->app->make(ProviderRegistry::class);
        });
    }

    /**
     * The captcha providers of the Leads forms (#7).
     *
     * @return list<ProviderDefinition>
     */
    private function captchaProviders(): array
    {
        return [
            new ProviderDefinition(
                key: TurnstileCaptcha::KEY,
                label: 'Cloudflare Turnstile',
                description: 'Keeps bots out of the website forms.',
                fields: TurnstileCaptcha::fields(),
                capabilities: [CaptchaVerifier::class => TurnstileCaptcha::class],
                module: 'leads',
                checker: TurnstileCaptcha::class,
            ),
            new ProviderDefinition(
                key: RecaptchaCaptcha::KEY,
                label: 'Google reCAPTCHA',
                description: 'Keeps bots out of the website forms. The form the CRM provides needs keys for the v2 checkbox.',
                fields: RecaptchaCaptcha::fields(),
                capabilities: [CaptchaVerifier::class => RecaptchaCaptcha::class],
                module: 'leads',
                checker: RecaptchaCaptcha::class,
            ),
        ];
    }

    /**
     * The ad platforms whose lead forms go to Leads (#8, #15), and that learn what
     * became of the leads (#10).
     *
     * @return list<ProviderDefinition>
     */
    private function adPlatforms(): array
    {
        return [
            new ProviderDefinition(
                key: MetaGraph::KEY,
                label: 'Meta',
                description: 'Takes over the leads of Facebook and Instagram lead ads from one Facebook page.',
                authType: AuthType::OAuth,
                capabilities: [AdLeadSource::class => MetaLeadSource::class],
                module: 'leads',
                checker: MetaConnectionChecker::class,
                webhookHandler: MetaWebhookHandler::class,
                appFields: MetaOAuth::appFields(),
                oauth: MetaOAuth::class,
                setupSteps: MetaOAuth::setupSteps(),
            ),
            new ProviderDefinition(
                key: MetaConversions::KEY,
                label: MetaConversions::LABEL,
                description: 'Tells Meta which leads from its ads became customers. Sends customer data, so it also has a switch of its own.',
                fields: MetaConversions::fields(),
                capabilities: [AdConversions::class => MetaConversions::class],
                module: 'leads',
                checker: MetaConversionsChecker::class,
                setupSteps: MetaConversions::setupSteps(),
            ),
            new ProviderDefinition(
                key: GoogleAdsLeadForms::KEY,
                label: GoogleAdsLeadForms::LABEL,
                description: 'Takes over the leads of the lead forms in your ads on Google Search, YouTube and Display.',
                fields: GoogleAdsLeadForms::fields(),
                capabilities: [AdLeadSource::class => GoogleAdsLeadForms::class],
                module: 'leads',
                webhookHandler: GoogleAdsWebhookHandler::class,
                setupSteps: GoogleAdsLeadForms::setupSteps(),
            ),
        ];
    }

    /**
     * The providers customers pay with (#46).
     *
     * @return list<ProviderDefinition>
     */
    private function paymentGateways(): array
    {
        return [
            new ProviderDefinition(
                key: StripeApi::KEY,
                label: StripeApi::LABEL,
                description: 'Lets customers pay invoices online, on a page of Stripe, or in person on a card reader.',
                fields: StripePaymentGateway::fields(),
                capabilities: [PaymentGateway::class => StripePaymentGateway::class, CardReaderGateway::class => StripeCardReaders::class],
                module: 'payments',
                checker: StripeConnectionChecker::class,
                webhookHandler: StripeWebhookHandler::class,
                setupSteps: StripePaymentGateway::setupSteps(),
            ),
        ];
    }

    /**
     * What sends the emails to customers and reports whether they arrive (#55).
     *
     * @return list<ProviderDefinition>
     */
    private function emailServices(): array
    {
        return [
            new ProviderDefinition(
                key: PostmarkApi::KEY,
                label: PostmarkApi::LABEL,
                description: 'Sends the emails to customers and reports which arrived and which came back.',
                fields: PostmarkApi::fields(),
                capabilities: [EmailService::class => PostmarkEmails::class],
                module: 'communications',
                checker: PostmarkConnectionChecker::class,
                webhookHandler: PostmarkWebhookHandler::class,
                setupSteps: PostmarkApi::setupSteps(),
            ),
        ];
    }

    /**
     * SMS and calls (#12, #13, #32).
     *
     * @return list<ProviderDefinition>
     */
    private function phoneServices(): array
    {
        return [
            new ProviderDefinition(
                key: TwilioApi::KEY,
                label: TwilioApi::LABEL,
                description: 'Sends SMS to customers and staff, calls customers from the CRM, and catches missed calls.',
                fields: TwilioApi::fields(),
                capabilities: [MessageChannel::class => TwilioSms::class, TelephonyProvider::class => TwilioCalls::class],
                module: 'communications',
                checker: TwilioConnectionChecker::class,
                webhookHandler: TwilioWebhookHandler::class,
                setupSteps: TwilioApi::setupSteps(),
            ),
        ];
    }

    /**
     * The mailboxes users connect themselves (#52).
     *
     * @return list<ProviderDefinition>
     */
    private function mailboxes(): array
    {
        return [
            new ProviderDefinition(
                key: GoogleApi::KEY,
                label: GoogleApi::LABEL,
                description: 'Lets each user connect their own Google mailbox, to write to customers from it and to log the emails with them.',
                authType: AuthType::OAuth,
                perUser: true,
                capabilities: [MailboxProvider::class => GmailMailbox::class],
                module: 'communications',
                checker: GoogleConnectionChecker::class,
                appFields: GoogleWorkspaceOAuth::appFields(),
                oauth: GoogleWorkspaceOAuth::class,
                setupSteps: GoogleWorkspaceOAuth::setupSteps(),
                permission: ConnectMailbox::PERMISSION,
                ownPage: 'communications.mailbox.show',
            ),
        ];
    }

    /**
     * The messaging apps customers write with (#11, #15).
     *
     * @return list<ProviderDefinition>
     */
    private function messagingApps(): array
    {
        return [
            new ProviderDefinition(
                key: WhatsAppChats::KEY,
                label: WhatsAppChats::LABEL,
                description: 'Brings messages from WhatsApp into the CRM as chats and leads, and sends your answers.',
                fields: WhatsAppChats::fields(),
                capabilities: [ChatProvider::class => WhatsAppChats::class],
                module: 'communications',
                checker: WhatsAppConnectionChecker::class,
                webhookHandler: WhatsAppWebhookHandler::class,
                setupSteps: WhatsAppChats::setupSteps(),
            ),
            new ProviderDefinition(
                key: MessengerChats::KEY,
                label: MessengerChats::LABEL,
                description: 'Brings messages to your Facebook page, and from the Chat button of your Google listing, into the CRM as chats and leads, and sends your answers.',
                fields: MessengerChats::fields(),
                capabilities: [ChatProvider::class => MessengerChats::class],
                module: 'communications',
                checker: MessengerConnectionChecker::class,
                webhookHandler: MessengerWebhookHandler::class,
                setupSteps: MessengerChats::setupSteps(),
            ),
        ];
    }

    /**
     * The accounting systems invoices are sent to (#51).
     *
     * @return list<ProviderDefinition>
     */
    private function accountingSystems(): array
    {
        return [
            new ProviderDefinition(
                key: XeroApi::KEY,
                label: XeroApi::LABEL,
                description: 'Sends invoices, credit notes and payments to your books in Xero.',
                authType: AuthType::OAuth,
                capabilities: [AccountingSystem::class => XeroAccounting::class],
                module: 'accounting',
                checker: XeroConnectionChecker::class,
                appFields: XeroOAuth::appFields(),
                oauth: XeroOAuth::class,
                setupSteps: XeroOAuth::setupSteps(),
                accountNoun: 'organisation',
            ),
        ];
    }

    /**
     * The services that write summaries and drafts (#70).
     *
     * @return list<ProviderDefinition>
     */
    private function aiServices(): array
    {
        return [
            new ProviderDefinition(
                key: AnthropicApi::KEY,
                label: AnthropicApi::LABEL,
                description: 'Sums up deals and drafts answers to customers when somebody asks for it. Sends customer data to Anthropic.',
                fields: AnthropicApi::fields(),
                capabilities: [TextModel::class => AnthropicTextModel::class],
                module: 'ai',
                checker: AnthropicConnectionChecker::class,
                setupSteps: AnthropicApi::setupSteps(),
            ),
        ];
    }

    /**
     * Where copies of the backups go (#68).
     *
     * @return list<ProviderDefinition>
     */
    private function backupStorage(): array
    {
        return [
            new ProviderDefinition(
                key: S3Backups::KEY,
                label: S3Backups::LABEL,
                description: 'Keeps encrypted copies of the backups away from this server, also in Cloudflare R2 or Backblaze B2.',
                fields: S3Backups::fields(),
                capabilities: [BackupStorage::class => S3Backups::class],
                checker: S3ConnectionChecker::class,
                setupSteps: S3Backups::setupSteps(),
            ),
        ];
    }

    /**
     * The map of the dispatch board (#59).
     *
     * @return list<ProviderDefinition>
     */
    private function maps(): array
    {
        return [
            new ProviderDefinition(
                key: GoogleMaps::KEY,
                label: GoogleMaps::LABEL,
                description: 'Shows the jobs of a day on a map on the Dispatch page. Sends the addresses of jobs to Google.',
                fields: GoogleMaps::fields(),
                capabilities: [MapProvider::class => GoogleMaps::class],
                module: 'scheduling',
                checker: GoogleMapsConnectionChecker::class,
                setupSteps: GoogleMaps::setupSteps(),
            ),
        ];
    }

    /**
     * Integrations' permissions (DES-0004 "Authorization & tenancy").
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        return [
            new PermissionDefinition(
                name: 'integrations.connection.view',
                label: 'View integration connections',
                description: 'See the connected services, their status and when they were last checked.',
                group: 'Connections',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'integrations.connection.manage',
                label: 'Manage integration connections',
                description: 'Connect services, change their keys and settings, and disconnect them.',
                group: 'Connections',
                defaultRoles: [DefaultRole::Admin->value],
            ),
        ];
    }
}
