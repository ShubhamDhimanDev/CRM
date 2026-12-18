<?php

namespace App\Modules\Automation\Providers;

use App\Modules\Automation\AutomationModule;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AutomationServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(AutomationRegistry::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        Relation::enforceMorphMap([
            'automation.rule' => AutomationRule::class,
            'automation.scheduled_action' => ScheduledAction::class,
            'automation.run' => AutomationRun::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(AutomationModule::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        /*
         * Modules register their triggers when the registry is first
         * resolved; resolving it once every provider has booted makes
         * Automation listen to every trigger event in every process.
         */
        $this->app->booted(function (): void {
            $this->app->make(AutomationRegistry::class);
        });
    }

    /**
     * Automation's permissions (DES-0008 "Admin and permissions").
     *
     * @return list<PermissionDefinition>
     */
    private function permissions(): array
    {
        return [
            new PermissionDefinition(
                name: 'automation.rule.update',
                label: 'Manage automation rules',
                description: 'Switch automation rules on and off and change their step parameters.',
                group: 'Automation rules',
                defaultRoles: [DefaultRole::Admin->value],
            ),
            new PermissionDefinition(
                name: 'automation.run.view',
                label: 'View the automation run log',
                description: 'See the run log and the pending steps of every rule and record.',
                group: 'Automation rules',
                defaultRoles: [DefaultRole::Admin->value, DefaultRole::Manager->value],
            ),
        ];
    }
}
