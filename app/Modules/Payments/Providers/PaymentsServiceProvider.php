<?php

namespace App\Modules\Payments\Providers;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineEntryTypeRegistry;
use App\Modules\Activities\Data\TimelineEntryType;
use App\Modules\Billing\Contracts\InvoicePanelRegistry;
use App\Modules\Billing\Contracts\InvoicePaymentOptions;
use App\Modules\Billing\Data\InvoicePanel;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Contracts\ContactErasureParticipants;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Payments\Access\CheckoutsOfErasedContact;
use App\Modules\Payments\Actions\AlertAccountsOfRefund;
use App\Modules\Payments\Actions\PaymentTimeline;
use App\Modules\Payments\Data\Settings\CardReaderSettings;
use App\Modules\Payments\Data\Settings\OnlinePaymentSettings;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\PaymentsModule;
use App\Modules\Payments\Policies\PaymentPolicy;
use App\Modules\Payments\Policies\PaymentRefundPolicy;
use App\Modules\Payments\Queries\CardReaderSettingsPage;
use App\Modules\Payments\Queries\CustomerPayments;
use App\Modules\Payments\Queries\PaymentMoneyValues;
use App\Modules\Payments\Queries\PaymentsOfInvoice;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\MoneyValueRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PaymentsServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->bind(InvoicePaymentOptions::class, CustomerPayments::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->callAfterResolving(ContactErasureParticipants::class, function (ContactErasureParticipants $participants): void {
            $participants->register(CheckoutsOfErasedContact::class);
        });

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(PaymentRefund::class, PaymentRefundPolicy::class);

        Relation::enforceMorphMap([
            PaymentCheckout::ALIAS => PaymentCheckout::class,
            Payment::ALIAS => Payment::class,
            PaymentRefund::ALIAS => PaymentRefund::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(PaymentsModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(InvoicePanelRegistry::class, function (InvoicePanelRegistry $panels): void {
            $panels->register(new InvoicePanel(
                key: 'payments.invoice_payments',
                label: __('Payments'),
                module: PaymentsModule::key(),
                component: 'payments/invoice-payments',
                props: fn (Invoice $invoice, User $user): ?array => app(PaymentsOfInvoice::class)->handle($invoice, $user),
                order: 10,
            ));
        });

        $this->callAfterResolving(TimelineEntryTypeRegistry::class, function (TimelineEntryTypeRegistry $types): void {
            $types->register(
                new TimelineEntryType(PaymentTimeline::FAILED, __('Online payment failed'), 'circle-x'),
                new TimelineEntryType(PaymentTimeline::REFUNDED, __('Refund'), 'rotate-ccw'),
            );
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: AlertAccountsOfRefund::TYPE,
                label: 'Refund made',
                description: 'When a payment was refunded at the payment provider, or such a refund failed.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ));
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: OnlinePaymentSettings::group(), module: PaymentsModule::key(), label: 'Online payments', group: AdminGroup::Commerce, order: 60,
                page: 'payments/admin/settings/online', permission: 'payments.settings.update', settingsClass: OnlinePaymentSettings::class,
                description: 'Whether customers may pay a part of an invoice online.',
            ));
            $sections->add(new SettingsSection(
                key: CardReaderSettings::group(), module: PaymentsModule::key(), label: 'Card readers', group: AdminGroup::Commerce, order: 65,
                page: 'payments/admin/settings/card-readers', permission: 'payments.settings.update', settingsClass: CardReaderSettings::class,
                description: 'The readers staff use to take card payments in person.',
                props: fn (CardReaderSettingsPage $page): array => $page->props(),
            ));
        });

        $this->callAfterResolving(MoneyValueRegistry::class, function (MoneyValueRegistry $registry): void {
            $registry->register(PaymentMoneyValues::class);
        });
    }

    /**
     * The payment permissions with their DES-0011 default grants. Payments
     * are seen with their invoice, so there is no view permission.
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        $scoped = fn (string $name, string $label, string $description, array $scopes): PermissionDefinition => new PermissionDefinition(
            name: $name,
            label: $label,
            description: $description,
            group: 'Payments',
            scoped: true,
            defaultScopes: $scopes,
        );

        return [
            $scoped(Payment::RECORD_PERMISSION, 'Record payments', 'Enter payments received by bank transfer, cash or other ways, and take card payments with a card reader.', [
                DefaultRole::Admin->value => VisibilityScope::All,
                DefaultRole::Accounts->value => VisibilityScope::All,
                DefaultRole::Manager->value => VisibilityScope::Team,
            ]),
            new PermissionDefinition(
                name: Payment::REVERSE_PERMISSION,
                label: 'Reverse payments',
                description: 'Undo payments that were entered by mistake.',
                group: 'Payments',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
            new PermissionDefinition(
                name: PaymentRefund::CREATE_PERMISSION,
                label: 'Refund payments',
                description: 'Give customers money back, online or noted by hand.',
                group: 'Payments',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
            new PermissionDefinition(
                name: PaymentRefund::ACKNOWLEDGE_PERMISSION,
                label: 'Confirm refunds',
                description: 'Confirm refunds that were made at the payment provider.',
                group: 'Payments',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
            new PermissionDefinition(
                name: 'payments.settings.update',
                label: 'Change payment settings',
                description: 'Allow part payments online, set the smallest amount and choose the card readers.',
                group: 'Payments',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ),
        ];
    }
}
