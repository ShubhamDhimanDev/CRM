<?php

namespace App\Modules\Automation\Providers;

use App\Modules\Automation\Access\StepsOfErasedRecords;
use App\Modules\Automation\AutomationModule;
use App\Modules\Automation\Console\Commands\SweepAutomationCommand;
use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\RecordSubjects;
use App\Modules\Automation\Database\PackSeeders\AutomationSeeder;
use App\Modules\Automation\Listeners\NotifyRuleFailed;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Automation\Queries\AutomationLog;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Data\NotificationType;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Contracts\PackSectionRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordTraceErasers;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\NavigationItem;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\AdminGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\NavigationArea;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AutomationServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(AutomationRegistry::class);
        $this->app->singleton(RecordSubjects::class);

        /*
         * Built per resolution from the current regional settings, so a
         * timezone change applies to the next job or request.
         */
        $this->app->bind(Clock::class, fn (Application $app): Clock => Clock::fromSettings($app->make(Settings::class)));
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->callAfterResolving(RecordTraceErasers::class, function (RecordTraceErasers $erasers): void {
            $erasers->register(StepsOfErasedRecords::class);
        });

        Route::middleware('web')->group(function (): void {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        });

        $this->callAfterResolving(NavigationRegistry::class, function (NavigationRegistry $navigation): void {
            $navigation->add(
                new NavigationItem(
                    key: 'automation.rules',
                    label: __('Automation rules'),
                    route: 'automation.rules.index',
                    icon: 'workflow',
                    module: AutomationModule::key(),
                    permission: NotifyRuleFailed::PERMISSION,
                    area: NavigationArea::Admin,
                    group: AdminGroup::System->value,
                    order: 30,
                ),
                new NavigationItem(
                    key: 'automation.log',
                    label: __('Automation log'),
                    route: 'automation.log.index',
                    icon: 'history',
                    module: AutomationModule::key(),
                    permission: AutomationLog::VIEW_PERMISSION,
                    area: NavigationArea::Admin,
                    group: AdminGroup::System->value,
                    order: 35,
                ),
            );
        });

        Relation::enforceMorphMap([
            'automation.rule' => AutomationRule::class,
            'automation.scheduled_action' => ScheduledAction::class,
            'automation.run' => AutomationRun::class,
            'automation.schedule' => AutomationSchedule::class,
        ]);

        $this->callAfterResolving(ModuleRegistry::class, function (ModuleRegistry $modules): void {
            $modules->register(AutomationModule::class);
        });

        $this->callAfterResolving(PackSectionRegistry::class, function (PackSectionRegistry $sections): void {
            $sections->register(AutomationSeeder::class);
        });

        $this->callAfterResolving(PermissionRegistry::class, function (PermissionRegistry $permissions): void {
            $permissions->register(...$this->permissions());
        });

        $this->callAfterResolving(NotificationTypeRegistry::class, function (NotificationTypeRegistry $types): void {
            $types->register(new NotificationType(
                key: NotifyRuleFailed::TYPE,
                label: 'Automation rule failed',
                description: 'When a step of an automation rule fails after its last try.',
                channels: [NotificationChannel::Database, NotificationChannel::Mail],
                defaults: [NotificationChannel::Mail],
            ));
        });

        /*
         * Scheduler entries run on UTC times (DES-0008 amendment
         * 2026-12-17): the sweep every minute plans local times itself,
         * and pruning runs daily at 03:00 UTC.
         */
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(SweepAutomationCommand::class)->everyMinute()->withoutOverlapping(SweepAutomationCommand::LOCK_MINUTES)->onOneServer();
            $schedule->command('model:prune', ['--model' => [ScheduledAction::class, AutomationRun::class]])->dailyAt('03:00')->onOneServer();
        });

        if ($this->app->runningInConsole()) {
            $this->commands([SweepAutomationCommand::class]);
        }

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
