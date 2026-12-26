<?php

namespace App\Modules\Quotes\Providers;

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
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Contracts\StagePurposeRegistry;
use App\Modules\Pipelines\Data\DealPanel;
use App\Modules\Pipelines\Data\StagePurpose;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\DocumentRegistry;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\NumberSequenceRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\PublicLinkRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\SearchProviderRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Data\SequenceDefinition;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use App\Modules\Quotes\Access\ContactsWithQuotes;
use App\Modules\Quotes\Access\QuotesOfErasedContact;
use App\Modules\Quotes\Access\QuotesOfMergedContact;
use App\Modules\Quotes\Actions\AcceptQuote;
use App\Modules\Quotes\Actions\EmailQuote;
use App\Modules\Quotes\Actions\QuoteTimeline;
use App\Modules\Quotes\Actions\SendQuote;
use App\Modules\Quotes\Automation\QuoteIsOpen;
use App\Modules\Quotes\Automation\QuoteSentTrigger;
use App\Modules\Quotes\Data\Settings\QuoteDefaultsSettings;
use App\Modules\Quotes\Documents\QuoteDocument;
use App\Modules\Quotes\Http\QuoteLinkHandler;
use App\Modules\Quotes\Listeners\NotifyQuoteAccepted;
use App\Modules\Quotes\MergeFields\QuoteMergeFields;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Policies\QuotePolicy;
use App\Modules\Quotes\Queries\QuoteList;
use App\Modules\Quotes\Queries\QuoteMoneyValues;
use App\Modules\Quotes\Queries\QuoteSearch;
use App\Modules\Quotes\Queries\QuotesOfDeal;
use App\Modules\Quotes\QuotesModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class QuotesServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        Gate::policy(Quote::class, QuotePolicy::class);

        Relation::enforceMorphMap([
            Quote::ALIAS => Quote::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(QuotesModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(QuoteList::class)->definition());
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: QuoteDefaultsSettings::group(), module: QuotesModule::key(), label: 'Quotes', group: AdminGroup::Commerce, order: 40,
                page: 'quotes/admin/settings/defaults', permission: 'platform.commerce_settings.update', settingsClass: QuoteDefaultsSettings::class,
                description: 'How long quotes are valid, and the texts a new quote starts with.',
            ));
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'quotes.quotes',
                label: 'Quotes',
                route: 'quotes.index',
                icon: 'file-text',
                module: QuotesModule::key(),
                permission: Quote::VIEW_PERMISSION,
                order: 17,
            ));
        });

        $this->callAfterResolving(SearchProviderRegistry::class, function (SearchProviderRegistry $providers): void {
            $providers->register(QuoteSearch::class);
        });

        $this->callAfterResolving(RecordSubjects::class, function (RecordSubjects $subjects): void {
            $subjects->register(Deal::ALIAS, Quote::ALIAS, fn (Model $deal): array => array_values(Quote::query()->where('deal_id', $deal->getKey())->pluck('id')->all()));
        });

        $this->callAfterResolving(DealPanelRegistry::class, function (DealPanelRegistry $panels): void {
            $panels->register(new DealPanel(
                key: 'quotes.deal_quotes',
                label: __('Quotes'),
                module: QuotesModule::key(),
                component: 'quotes/deal-quotes',
                props: fn (Deal $deal, User $user): array => app(QuotesOfDeal::class)->handle($deal, $user),
                order: 5,
                permission: Quote::VIEW_PERMISSION,
            ));
        });

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(QuoteTimeline::SENT, __('Quote sent'), 'send'),
                new TimelineEntryType(QuoteTimeline::ACCEPTED, __('Quote accepted'), 'circle-check'),
                new TimelineEntryType(QuoteTimeline::SUPERSEDED, __('Quote replaced'), 'replace'),
                new TimelineEntryType(QuoteTimeline::CANCELLED, __('Quote cancelled'), 'circle-x'),
            );
        });

        $this->callAfterResolving(StagePurposeRegistry::class, function (StagePurposeRegistry $purposes): void {
            $purposes->register(new StagePurpose(
                key: SendQuote::STAGE_PURPOSE,
                label: __('Quote sent'),
                module: QuotesModule::key(),
                description: __('Deals move here when a quote is sent.'),
            ));
            $purposes->register(new StagePurpose(
                key: AcceptQuote::STAGE_PURPOSE,
                label: __('Quote accepted'),
                module: QuotesModule::key(),
                description: __('Deals move here when the customer accepts a quote online.'),
            ));
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: NotifyQuoteAccepted::TYPE,
                label: 'Quote accepted',
                description: 'When a customer accepts a quote of yours or of a team you manage.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail, NotificationChannel::Push],
                defaults: [NotificationChannel::Mail, NotificationChannel::Push],
            ));
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addTrigger(new QuoteSentTrigger);
            $automation->addCondition(new QuoteIsOpen);
        });

        $this->callAfterResolving(TimelineTargetRegistry::class, function (TimelineTargetRegistry $targets): void {
            $targets->registerPart(Quote::ALIAS, fn (Model $quote): ?Model => $quote instanceof Quote ? $quote->deal : null);
        });

        $this->callAfterResolving(DocumentRegistry::class, function (DocumentRegistry $documents): void {
            $documents->register(QuoteDocument::class);
        });

        $this->callAfterResolving(PublicLinkRegistry::class, function (PublicLinkRegistry $links): void {
            $links->register(QuoteLinkHandler::class);
        });

        $this->callAfterResolving(RecordTypeRegistry::class, function (RecordTypeRegistry $types): void {
            $types->register(new RecordType(
                alias: Quote::ALIAS,
                label: 'Quote',
                pluralLabel: 'Quotes',
                model: Quote::class,
                title: fn (Model $quote): string => $quote instanceof Quote ? $quote->number : '',
                url: fn (Model $quote): string => route('quotes.show', $quote, absolute: false),
            ));
        });

        $this->callAfterResolving(MoneyValueRegistry::class, function (MoneyValueRegistry $registry): void {
            $registry->register(QuoteMoneyValues::class);
        });

        $this->callAfterResolving(NumberSequenceRegistry::class, function (NumberSequenceRegistry $sequences): void {
            $sequences->register(new SequenceDefinition(key: Quote::NUMBER_SEQUENCE, label: 'Quotes', pattern: 'Q-{SEQ:5}'));
        });

        $this->callAfterResolving(MergeFieldProviderRegistry::class, function (MergeFieldProviderRegistry $fields): void {
            $fields->register(QuoteMergeFields::class);
        });

        $this->callAfterResolving(TemplateRegistry::class, function (TemplateRegistry $templates): void {
            $templates->register(new TemplateDefinition(
                key: EmailQuote::TEMPLATE,
                label: 'Quote sent',
                module: QuotesModule::key(),
                channels: [ChannelType::Email],
                namespaces: ['brand', 'contact', 'deal', 'quote'],
                subject: Quote::class,
                records: fn (Quote $quote): array => ['contact' => $quote->contact, 'deal' => $quote->deal, 'quote' => $quote],
            ));
        });

        $this->callAfterResolving(ContactDeletionGuards::class, function (ContactDeletionGuards $guards): void {
            $guards->register(ContactsWithQuotes::class);
        });

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(QuotesOfErasedContact::class);
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(QuotesOfMergedContact::class);
        });
    }

    /**
     * The quote permissions with their DES-0009 default grants: agents their
     * own quotes, managers their team's, accounts read all.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        $scoped = fn (string $name, string $label, string $description, array $scopes): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: 'Quotes',
            scoped: true,
            defaultScopes: $scopes,
        );
        $worked = [
            DefaultRole::Admin->value => VisibilityScope::All,
            DefaultRole::Manager->value => VisibilityScope::Team,
            DefaultRole::Agent->value => VisibilityScope::Own,
        ];

        return [
            $scoped(Quote::VIEW_PERMISSION, 'View quotes', 'See and export quotes with their lines, totals and PDF.', [
                ...$worked,
                DefaultRole::Accounts->value => VisibilityScope::All,
            ]),
            new PermissionDefinition(
                name: Quote::CREATE_PERMISSION,
                label: 'Create quotes',
                description: 'Write new quotes on deals.',
                group: 'Quotes',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value],
            ),
            $scoped(Quote::UPDATE_PERMISSION, 'Edit quotes', 'Change drafts, make a new version of a sent quote and cancel quotes.', $worked),
            $scoped(Quote::SEND_PERMISSION, 'Send quotes', 'Send quotes to customers by email.', $worked),
        ];
    }
}
