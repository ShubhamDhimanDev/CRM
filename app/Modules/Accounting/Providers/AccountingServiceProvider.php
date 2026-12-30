<?php

namespace App\Modules\Accounting\Providers;

use App\Models\User;
use App\Modules\Accounting\AccountingModule;
use App\Modules\Accounting\Actions\AlertSyncProblems;
use App\Modules\Accounting\Data\Settings\AccountingSyncSettings;
use App\Modules\Accounting\Jobs\SendToAccounting;
use App\Modules\Accounting\Models\AccountingInvoice;
use App\Modules\Accounting\Models\AccountingLink;
use App\Modules\Accounting\Queries\InvoiceSyncPanel;
use App\Modules\Accounting\Queries\SyncSettingsPage;
use App\Modules\Billing\Contracts\InvoicePanelRegistry;
use App\Modules\Billing\Data\InvoicePanel;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\SettingsSectionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Data\SettingsSection;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AccountingServiceProvider extends ServiceProvider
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

        Relation::enforceMorphMap([
            AccountingLink::ALIAS => AccountingLink::class,
            AccountingInvoice::ALIAS => AccountingInvoice::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(AccountingModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(new PermissionDefinition(
                name: AlertSyncProblems::PERMISSION,
                label: 'Manage the accounting sync',
                description: 'Choose which accounts invoices and payments go to, start the sync, and hear of problems.',
                group: 'Accounting',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Accounts->value],
            ));
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: AlertSyncProblems::TYPE,
                label: 'Accounting sync problem',
                description: 'When invoices could not be sent to the accounting system, or need something done there.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ));
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: AccountingSyncSettings::group(), module: AccountingModule::key(), label: 'Accounting sync', group: AdminGroup::Commerce, order: 70,
                page: 'accounting/admin/settings/sync', permission: AlertSyncProblems::PERMISSION, settingsClass: AccountingSyncSettings::class,
                description: 'Sends issued invoices, credit notes, payments and refunds to your accounting system.',
                props: fn (SyncSettingsPage $page): array => $page->props(),
            ));
        });

        $this->callAfterResolving(InvoicePanelRegistry::class, function (InvoicePanelRegistry $panels): void {
            $panels->register(new InvoicePanel(
                key: 'accounting.invoice_sync',
                label: __('Accounting'),
                module: AccountingModule::key(),
                component: 'accounting/invoice-sync',
                props: fn (Invoice $invoice, User $user): ?array => $this->app->make(InvoiceSyncPanel::class)->props($invoice, $user),
                order: 20,
            ));
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new SendToAccounting, QueueName::Integrations->value)
                ->everyFiveMinutes()
                ->name('accounting:sync')
                ->onOneServer();
        });
    }
}
