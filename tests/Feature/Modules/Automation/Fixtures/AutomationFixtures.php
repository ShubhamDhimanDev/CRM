<?php

namespace Tests\Feature\Modules\Automation\Fixtures;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Platform\Data\Settings\ModuleSettings;
use App\Modules\Platform\Models\Setting;

/**
 * Set-up shared by the automation tests.
 */
final class AutomationFixtures
{
    /**
     * Registers the fixture modules (`registerFixtureModules()`), the test
     * trigger `ledger.entry_posted`, the test condition
     * `ledger.name_starts_with` and the given actions.
     */
    public static function register(TestAction ...$actions): AutomationRegistry
    {
        registerFixtureModules();

        $registry = app(AutomationRegistry::class);
        $registry->addTrigger(new TestTrigger);
        $registry->addCondition(new TestCondition);
        $registry->addAction(...$actions);

        return $registry;
    }

    /**
     * Stores module states without the dependency guard.
     *
     * @param  array<string, bool>  $states
     */
    public static function storeModuleStates(array $states): void
    {
        Setting::factory()->forGroup(ModuleSettings::class, ['states' => $states])->create();
    }
}
