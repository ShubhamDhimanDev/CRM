<?php

use App\Modules\Platform\Enums\DependencyKind;
use Tests\Unit\Architecture\ModuleBoundaries;

/*
|--------------------------------------------------------------------------
| Declared module graph (DES-0001 architecture-test rule 6)
|--------------------------------------------------------------------------
*/

test('the declared module graph is acyclic and keeps core modules off optional ones', function () {
    expect(ModuleBoundaries::graphViolations(ModuleBoundaries::modules()))->toBe([]);
});

test('the graph check reports invalid graphs', function (array $modules, string $violation) {
    expect(ModuleBoundaries::graphViolations($modules))->toContain($violation);
})->with([
    'a cycle across all dependency kinds' => [
        [
            'platform' => ['core' => true, 'dependencies' => []],
            'contacts' => ['core' => true, 'dependencies' => ['platform' => DependencyKind::Hard, 'leads' => DependencyKind::Event]],
            'leads' => ['core' => true, 'dependencies' => ['contacts' => DependencyKind::Hard]],
        ],
        'Dependency cycle: contacts -> leads -> contacts.',
    ],
    'a core module with a hard edge to an optional module' => [
        [
            'platform' => ['core' => true, 'dependencies' => ['billing' => DependencyKind::Hard]],
            'billing' => ['core' => false, 'dependencies' => []],
        ],
        'Core module [platform] has a hard dependency on optional module [billing].',
    ],
    'a dependency on an undeclared module' => [
        [
            'platform' => ['core' => true, 'dependencies' => []],
            'leads' => ['core' => true, 'dependencies' => ['pipelines' => DependencyKind::Hard]],
        ],
        '[leads] depends on unknown module [pipelines].',
    ],
    'a module depending on itself' => [
        [
            'platform' => ['core' => true, 'dependencies' => ['platform' => DependencyKind::Hard]],
        ],
        '[platform] depends on itself.',
    ],
]);

test('the graph check allows guarded edges from core to optional modules', function () {
    expect(ModuleBoundaries::graphViolations([
        'platform' => ['core' => true, 'dependencies' => []],
        'payments' => ['core' => false, 'dependencies' => ['platform' => DependencyKind::Hard]],
        'integrations' => ['core' => true, 'dependencies' => ['platform' => DependencyKind::Hard, 'payments' => DependencyKind::Guarded]],
    ]))->toBe([]);
});
