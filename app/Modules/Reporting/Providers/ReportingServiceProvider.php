<?php

namespace App\Modules\Reporting\Providers;

use App\Models\User;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Platform\Contracts\DashboardRegistry;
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
use App\Modules\Reporting\Automation\ReportSummaryTrigger;
use App\Modules\Reporting\Automation\SendReportSummariesStep;
use App\Modules\Reporting\Data\Settings\ReportSummarySettings;
use App\Modules\Reporting\Jobs\SendReportSummary;
use App\Modules\Reporting\Queries\Reports;
use App\Modules\Reporting\Queries\SalesDashboard;
use App\Modules\Reporting\Queries\SummaryRecipients;
use App\Modules\Reporting\ReportingModule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(ReportingModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(new PermissionDefinition(
                name: SalesDashboard::PERMISSION,
                label: 'View the sales dashboard',
                description: 'See the sales figures on the dashboard, worked out from the deals the user may see.',
                group: 'Reporting',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value, DefaultRole::Accounts->value],
            ), new PermissionDefinition(
                name: Reports::VIEW_PERMISSION,
                label: 'View reports',
                description: 'Open the sales and source reports, worked out from the deals the user may see.',
                group: 'Reporting',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Agent->value, DefaultRole::Accounts->value],
            ), new PermissionDefinition(
                name: Reports::EXPORT_PERMISSION,
                label: 'Export reports',
                description: 'Download a report the user may open as a CSV or PDF file.',
                group: 'Reporting',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value, DefaultRole::Accounts->value],
            ), new PermissionDefinition(
                name: 'reporting.settings.update',
                label: 'Change the report email',
                description: 'Choose whether and when the report is emailed, and who gets it.',
                group: 'Reporting',
                defaultRoles: [DefaultRole::Admin->value],
            ));
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(new NavigationItem(
                key: 'reporting.reports',
                label: 'Reports',
                route: 'reporting.reports.show',
                icon: 'chart-column',
                module: ReportingModule::key(),
                permission: Reports::VIEW_PERMISSION,
                order: 40,
            ));
        });

        $this->callAfterResolving(SettingsSectionRegistry::class, function (SettingsSectionRegistry $sections): void {
            $sections->add(new SettingsSection(
                key: ReportSummarySettings::group(), module: ReportingModule::key(), label: 'Report email', group: AdminGroup::Sales, order: 75,
                page: 'reporting/admin/settings/summary', permission: 'reporting.settings.update', settingsClass: ReportSummarySettings::class,
                description: 'The email with the figures of the last week or month.',
                props: fn (SummaryRecipients $recipients): array => ['users' => $recipients->possible()
                    ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'isOwner' => DefaultRole::isActiveOwner($user)])
                    ->all()],
            ));
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->registerSettingsGroups(ReportSummarySettings::class);
        });

        $this->callAfterResolving(AutomationRegistry::class, function (AutomationRegistry $automation): void {
            $automation->addRecurringTrigger($this->app->make(ReportSummaryTrigger::class));
            $automation->addAction($this->app->make(SendReportSummariesStep::class));
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: SendReportSummary::TYPE,
                label: 'Report by email',
                description: 'The figures of the last week or month, when an administrator chose you for it.',
                channels: [NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ));
        });

        $this->callAfterResolving(DashboardRegistry::class, function (DashboardRegistry $dashboard): void {
            $dashboard->register(new DashboardSection(
                key: 'reporting.sales',
                label: __('Sales'),
                module: ReportingModule::key(),
                component: 'reporting/sales-dashboard',
                props: fn (User $user): ?array => app(SalesDashboard::class)->handle($user),
                order: 10,
                permission: SalesDashboard::PERMISSION,
            ));
        });
    }
}
