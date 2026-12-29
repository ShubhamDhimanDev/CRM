<?php

namespace App\Modules\Billing\Providers;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Contracts\RecordSubjects;
use App\Modules\Billing\Access\ContactsWithInvoices;
use App\Modules\Billing\Access\DealsWithInvoices;
use App\Modules\Billing\Access\InvoicesOfErasedContact;
use App\Modules\Billing\Access\InvoicesOfMergedContact;
use App\Modules\Billing\Actions\AlertInvoiceOverdue;
use App\Modules\Billing\Actions\AlertInvoiceToReview;
use App\Modules\Billing\Actions\InvoiceTimeline;
use App\Modules\Billing\Actions\SendCreditNote;
use App\Modules\Billing\Actions\SendInvoice;
use App\Modules\Billing\Automation\AlertAccountsOverdueStep;
use App\Modules\Billing\Automation\InvoiceIssuedTrigger;
use App\Modules\Billing\Automation\InvoiceIsUnpaid;
use App\Modules\Billing\Automation\MarkOverdueStep;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Contracts\InvoicePanelRegistry;
use App\Modules\Billing\Data\Settings\InvoicingSettings;
use App\Modules\Billing\Documents\CreditNoteDocument;
use App\Modules\Billing\Documents\InvoiceDocument;
use App\Modules\Billing\Enums\InvoiceAutoMode;
use App\Modules\Billing\Enums\InvoiceTrigger;
use App\Modules\Billing\Http\InvoiceLinkHandler;
use App\Modules\Billing\Jobs\SendPaymentReceipt;
use App\Modules\Billing\Listeners\AlertAccountsOfPayment;
use App\Modules\Billing\MergeFields\CreditNoteMergeFields;
use App\Modules\Billing\MergeFields\InvoiceMergeFields;
use App\Modules\Billing\MergeFields\PaymentMergeFields;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Policies\CreditNotePolicy;
use App\Modules\Billing\Policies\InvoicePolicy;
use App\Modules\Billing\Queries\CompanyCredit;
use App\Modules\Billing\Queries\CreditNoteList;
use App\Modules\Billing\Queries\InvoiceList;
use App\Modules\Billing\Queries\InvoiceMoneyValues;
use App\Modules\Billing\Queries\InvoiceSearch;
use App\Modules\Billing\Queries\InvoicesOfDeal;
use App\Modules\Communications\Contracts\MergeFieldProviderRegistry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\TemplateDefinition;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Contacts\Contracts\CompanyPanelRegistry;
use App\Modules\Contacts\Contracts\ContactDeletionGuards;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Data\CompanyPanel;
use App\Modules\Contacts\Models\Company;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Pipelines\Contracts\DealDeletionGuards;
use App\Modules\Pipelines\Contracts\DealPanelRegistry;
use App\Modules\Pipelines\Data\DealPanel;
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
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Data\SequenceDefinition;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class BillingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(InvoicePanelRegistry::class);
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

        Gate::policy(Invoice::class, InvoicePolicy::class);
        Gate::policy(CreditNote::class, CreditNotePolicy::class);

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: InvoicingSettings::group(), module: BillingModule::key(), label: 'Invoices', group: AdminGroup::Commerce, order: 50,
                page: 'billing/admin/settings/invoicing', permission: 'billing.settings.update', settingsClass: InvoicingSettings::class,
                description: 'When the CRM makes an invoice by itself, and what happens to it then.',
                props: fn (): array => [
                    'triggers' => array_map(fn (InvoiceTrigger $trigger): array => ['value' => $trigger->value, 'label' => $trigger->label()], $this->offeredTriggers()),
                    'autoModes' => array_map(fn (InvoiceAutoMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()], InvoiceAutoMode::cases()),
                ],
            ));
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'billing.invoices',
                label: 'Invoices',
                route: 'invoices.index',
                icon: 'receipt',
                module: BillingModule::key(),
                permission: Invoice::VIEW_PERMISSION,
                order: 18,
            ));
            $navigation->add(new NavigationItem(
                key: 'billing.credit_notes',
                label: 'Credit notes',
                route: 'credit-notes.index',
                icon: 'receipt-text',
                module: BillingModule::key(),
                permission: Invoice::VIEW_PERMISSION,
                order: 19,
            ));
        });

        $this->callAfterResolving(RecordSubjects::class, function (RecordSubjects $subjects): void {
            $subjects->register(Deal::ALIAS, Invoice::ALIAS, fn (Model $deal): array => array_values(Invoice::query()->where('deal_id', $deal->getKey())->pluck('id')->all()));
        });

        $this->callAfterResolving(DealPanelRegistry::class, function (DealPanelRegistry $panels): void {
            $panels->register(new DealPanel(
                key: 'billing.deal_invoices',
                label: __('Invoices'),
                module: BillingModule::key(),
                component: 'billing/deal-invoices',
                props: fn (Deal $deal, User $user): array => app(InvoicesOfDeal::class)->handle($deal, $user),
                order: 6,
                permission: Invoice::VIEW_PERMISSION,
            ), new DealPanel(
                key: 'billing.company_credit',
                label: __('Credit of the company'),
                module: BillingModule::key(),
                component: 'billing/company-credit',
                props: function (Deal $deal): ?array {
                    $company = Company::ofContact($deal->contact_id);

                    return $company === null ? null : ['credit' => app(CompanyCredit::class)->totals($company)];
                },
                order: 2,
                permission: Invoice::VIEW_PERMISSION,
            ));
        });

        $this->callAfterResolving(CompanyPanelRegistry::class, function (CompanyPanelRegistry $panels): void {
            $panels->register(new CompanyPanel(
                key: 'billing.company_credit',
                label: __('Unpaid invoices'),
                module: BillingModule::key(),
                component: 'billing/company-credit',
                props: fn (Company $company, User $user): array => [
                    'credit' => app(CompanyCredit::class)->totals($company),
                    'unpaid' => app(CompanyCredit::class)->unpaidInvoices($company, $user),
                ],
                order: 10,
                permission: Invoice::VIEW_PERMISSION,
            ));
        });

        Relation::enforceMorphMap([
            Invoice::ALIAS => Invoice::class,
            CreditNote::ALIAS => CreditNote::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(BillingModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(RecordTypeRegistry::class, function (RecordTypeRegistry $types): void {
            $types->register(new RecordType(
                alias: Invoice::ALIAS,
                label: 'Invoice',
                pluralLabel: 'Invoices',
                model: Invoice::class,
                title: fn (Model $invoice): string => $invoice instanceof Invoice ? ($invoice->number ?? __('Draft')) : '',
                url: fn (Model $invoice): string => route('invoices.show', $invoice, absolute: false),
            ));
            $types->register(new RecordType(
                alias: CreditNote::ALIAS,
                label: 'Credit note',
                pluralLabel: 'Credit notes',
                model: CreditNote::class,
                title: fn (Model $creditNote): string => $creditNote instanceof CreditNote ? $creditNote->number : '',
                url: fn (Model $creditNote): string => route('credit-notes.show', $creditNote, absolute: false),
            ));
        });

        $this->callAfterResolving(MoneyValueRegistry::class, function (MoneyValueRegistry $registry): void {
            $registry->register(InvoiceMoneyValues::class);
        });

        $this->callAfterResolving(NumberSequenceRegistry::class, function (NumberSequenceRegistry $sequences): void {
            $sequences->register(new SequenceDefinition(key: Invoice::NUMBER_SEQUENCE, label: 'Invoices', pattern: 'INV-{SEQ:5}'));
            $sequences->register(new SequenceDefinition(key: CreditNote::NUMBER_SEQUENCE, label: 'Credit notes', pattern: 'CN-{SEQ:5}'));
        });

        $this->callAfterResolving(ListRegistry::class, function (ListRegistry $lists): void {
            $lists->define($this->app->make(InvoiceList::class)->definition());
            $lists->define($this->app->make(CreditNoteList::class)->definition());
        });

        $this->callAfterResolving(SearchProviderRegistry::class, function (SearchProviderRegistry $providers): void {
            $providers->register(InvoiceSearch::class);
        });

        $this->callAfterResolving(DocumentRegistry::class, function (DocumentRegistry $documents): void {
            $documents->register(InvoiceDocument::class);
            $documents->register(CreditNoteDocument::class);
        });

        $this->callAfterResolving(PublicLinkRegistry::class, function (PublicLinkRegistry $links): void {
            $links->register(InvoiceLinkHandler::class);
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addTrigger(new InvoiceIssuedTrigger);
            $automation->addCondition($this->app->make(InvoiceIsUnpaid::class));
            $automation->addAction($this->app->make(MarkOverdueStep::class), $this->app->make(AlertAccountsOverdueStep::class));
        });

        $this->callAfterResolving(MergeFieldProviderRegistry::class, function (MergeFieldProviderRegistry $fields): void {
            $fields->register(InvoiceMergeFields::class, PaymentMergeFields::class, CreditNoteMergeFields::class);
        });

        $this->callAfterResolving(TemplateRegistry::class, function (TemplateRegistry $templates): void {
            $templates->register(
                $this->invoiceTemplate(SendInvoice::TEMPLATE, 'Invoice sent'),
                // The receipt also gets the payment, a `ReceivedPayment`.
                $this->invoiceTemplate(SendPaymentReceipt::TEMPLATE, 'Payment receipt', ['payment']),
                $this->invoiceTemplate('invoice_overdue', 'Invoice overdue'),
                new TemplateDefinition(
                    key: SendCreditNote::TEMPLATE,
                    label: 'Credit note sent',
                    module: BillingModule::key(),
                    channels: [ChannelType::Email],
                    namespaces: ['brand', 'contact', 'deal', 'invoice', 'credit_note'],
                    subject: CreditNote::class,
                    records: fn (CreditNote $creditNote): array => [
                        'contact' => $creditNote->contact,
                        'deal' => $creditNote->invoice->deal,
                        'invoice' => $creditNote->invoice,
                        'credit_note' => $creditNote,
                    ],
                ),
            );
        });

        $this->callAfterResolving(ContactDeletionGuards::class, function (ContactDeletionGuards $guards): void {
            $guards->register(ContactsWithInvoices::class);
        });

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(InvoicesOfErasedContact::class);
        });

        $this->callAfterResolving(ContactMergeParticipants::class, function (ContactMergeParticipants $participants): void {
            $participants->register(InvoicesOfMergedContact::class);
        });

        $this->callAfterResolving(DealDeletionGuards::class, function (DealDeletionGuards $guards): void {
            $guards->register(DealsWithInvoices::class);
        });

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(InvoiceTimeline::CREATED, __('Invoice draft created'), 'receipt'),
                new TimelineEntryType(InvoiceTimeline::ISSUED, __('Invoice issued'), 'receipt'),
                new TimelineEntryType(InvoiceTimeline::SENT, __('Invoice sent'), 'send'),
                new TimelineEntryType(InvoiceTimeline::VIEWED, __('Invoice opened'), 'eye'),
                new TimelineEntryType(InvoiceTimeline::PAYMENT_RECEIVED, __('Payment received'), 'credit-card'),
                new TimelineEntryType(InvoiceTimeline::PAYMENT_REVERSED, __('Payment undone'), 'rotate-ccw'),
                new TimelineEntryType(InvoiceTimeline::PAID, __('Invoice paid'), 'circle-check'),
                new TimelineEntryType(InvoiceTimeline::OVERDUE, __('Invoice overdue'), 'clock-alert'),
                new TimelineEntryType(InvoiceTimeline::VOIDED, __('Invoice voided'), 'circle-x'),
                new TimelineEntryType(InvoiceTimeline::CREDITED, __('Credit note issued'), 'receipt'),
                new TimelineEntryType(InvoiceTimeline::CREDIT_NOTE_SENT, __('Credit note sent'), 'send'),
                new TimelineEntryType(InvoiceTimeline::CREDIT_NOTE_VOIDED, __('Credit note voided'), 'circle-x'),
                new TimelineEntryType(InvoiceTimeline::DISCARDED, __('Invoice draft discarded'), 'circle-x'),
            );
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: AlertInvoiceToReview::TYPE,
                label: 'Invoice to review',
                description: 'When the CRM made an invoice that waits as a draft or could not be sent.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: AlertAccountsOfPayment::PAID,
                label: 'Invoice paid',
                description: 'When a payment settles an invoice in full.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: AlertInvoiceOverdue::TYPE,
                label: 'Invoice overdue',
                description: 'When an invoice is still unpaid some days after it was due.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ), new NotificationType(
                key: AlertAccountsOfPayment::OVERPAID,
                label: 'Too much paid',
                description: 'When more was paid than is due, or a void invoice was paid.',
                channels: [NotificationChannel::Database],
            ));
        });
    }

    /**
     * @param  list<string>  $extraNamespaces  Filled by the sender, not from the invoice
     * @return TemplateDefinition<Invoice>
     */
    private function invoiceTemplate(string $key, string $label, array $extraNamespaces = []): TemplateDefinition
    {
        return new TemplateDefinition(
            key: $key,
            label: $label,
            module: BillingModule::key(),
            channels: [ChannelType::Email],
            namespaces: ['brand', 'contact', 'deal', 'invoice', ...$extraNamespaces],
            subject: Invoice::class,
            records: fn (Invoice $invoice): array => ['contact' => $invoice->contact, 'deal' => $invoice->deal, 'invoice' => $invoice],
        );
    }

    /**
     * "Job completed" needs the bookings of Scheduling; it stays in the list
     * while it is chosen, so the page never shows another choice than the
     * stored one.
     *
     * @return list<InvoiceTrigger>
     */
    private function offeredTriggers(): array
    {
        $isOffered = app(ModuleRegistry::class)->isEnabled('scheduling')
            || app(Settings::class)->get(InvoicingSettings::class)->trigger === InvoiceTrigger::JobCompleted;

        return array_values(array_filter(InvoiceTrigger::cases(), fn (InvoiceTrigger $trigger): bool => $isOffered || $trigger !== InvoiceTrigger::JobCompleted));
    }

    /**
     * The invoice permissions with their DES-0011 default grants: accounts
     * and admins everything, managers their team's invoices without voiding
     * and export, agents read their own.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        $scoped = fn (string $name, string $label, string $description, array $scopes): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: 'Billing',
            scoped: true,
            defaultScopes: $scopes,
        );
        $finance = [
            DefaultRole::Admin->value => VisibilityScope::All,
            DefaultRole::Accounts->value => VisibilityScope::All,
        ];
        $worked = [...$finance, DefaultRole::Manager->value => VisibilityScope::Team];

        return [
            $scoped(Invoice::VIEW_PERMISSION, 'View invoices', 'See invoices with their lines, payments and PDF.', [
                ...$worked,
                DefaultRole::Agent->value => VisibilityScope::Own,
            ]),
            new PermissionDefinition(
                name: Invoice::CREATE_PERMISSION,
                label: 'Create invoices',
                description: 'Write new invoices by hand.',
                group: 'Billing',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value, DefaultRole::Manager->value],
            ),
            $scoped(Invoice::UPDATE_PERMISSION, 'Edit invoice drafts', 'Change and discard invoices that are not issued yet.', $worked),
            $scoped(Invoice::ISSUE_PERMISSION, 'Issue invoices', 'Give invoices their number and date. An issued invoice cannot be changed.', $worked),
            $scoped(Invoice::SEND_PERMISSION, 'Send invoices', 'Send invoices to customers by email.', $worked),
            $scoped(Invoice::VOID_PERMISSION, 'Void invoices', 'Cancel issued invoices that have no payment.', $finance),
            $scoped(Invoice::EXPORT_PERMISSION, 'Export invoices', 'Download the lists of invoices and credit notes as a CSV file.', $finance),
            $scoped(CreditNote::ISSUE_PERMISSION, 'Issue credit notes', 'Credit issued invoices in whole or in part. It lowers what the customer owes.', $finance),
            $scoped(CreditNote::VOID_PERMISSION, 'Void credit notes', 'Cancel credit notes that were made by mistake.', $finance),
            new PermissionDefinition(
                name: 'billing.settings.update',
                label: 'Change invoice settings',
                description: 'Choose when invoices are created and what happens to them.',
                group: 'Billing',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
        ];
    }
}
