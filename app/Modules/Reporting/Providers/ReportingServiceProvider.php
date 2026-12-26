<?php

namespace App\Modules\Reporting\Providers;

use App\Models\User;
use App\Modules\Platform\Contracts\DashboardRegistry;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\DashboardSection;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Reporting\Queries\SalesDashboard;
use App\Modules\Reporting\ReportingModule;
use Illuminate\Support\ServiceProvider;

class ReportingServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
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
