<?php

use App\Modules\Platform\Data\Settings\ModuleSettings;

test('the pages of a switched-off module are gone, also for an admin', function (string $module, array $routes) {
    storeSettings(ModuleSettings::class, ['states' => [$module => false]]);
    $this->actingAs(adminUser());

    foreach ($routes as $route) {
        $this->get(route($route))->assertNotFound();
    }
})->with([
    'scheduling' => ['scheduling', ['scheduling.calendar', 'scheduling.my-jobs', 'scheduling.technicians.index']],
]);
