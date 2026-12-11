<?php

use App\Modules\Platform\Enums\DependencyKind;
use Tests\Unit\Architecture\ModuleBoundaries;

/*
|--------------------------------------------------------------------------
| Module boundaries (DES-0001 architecture-test rules 1-4)
|--------------------------------------------------------------------------
|
| Every rule runs once per module found by ModuleBoundaries, so a new
| module is covered as soon as its folder and definition class exist.
| A module's definition class is checked too: it uses Platform's
| ModuleDefinition and DependencyKind, which are public, so every module
| must declare Platform like any other dependency.
|
*/

dataset('module folders', fn (): array => ModuleBoundaries::folders());

dataset('modules', fn (): array => array_keys(ModuleBoundaries::modules()));

/**
 * The namespaces of other modules that the given module may not use;
 * the callback receives the declared dependency kind (null when undeclared)
 * and the other module's folder.
 *
 * @param  callable(?DependencyKind, string): list<string>  $forbiddenFor
 * @return list<string>
 */
function forbiddenNamespacesFor(string $key, callable $forbiddenFor): array
{
    $modules = ModuleBoundaries::modules();
    $forbidden = [];

    foreach ($modules as $otherKey => $other) {
        if ($otherKey !== $key) {
            $forbidden = [
                ...$forbidden,
                ...$forbiddenFor($modules[$key]['dependencies'][$otherKey] ?? null, $other['folder']),
            ];
        }
    }

    return $forbidden;
}

arch('rule 1: module internals are only used inside their own module', function (string $folder) {
    expect(ModuleBoundaries::internalNamespacesOf($folder))
        ->toOnlyBeUsedIn(ModuleBoundaries::namespaceOf($folder));
})->with('module folders');

arch('rule 2: modules use only modules they declare, and event-only dependencies only through Events', function (string $key) {
    $forbidden = forbiddenNamespacesFor($key, fn (?DependencyKind $kind, string $folder): array => match ($kind) {
        null => [ModuleBoundaries::namespaceOf($folder)],
        DependencyKind::Event => ModuleBoundaries::namespacesOutside($folder, ['Events']),
        default => [],
    });

    if ($forbidden === []) {
        $this->expectNotToPerformAssertions();

        return;
    }

    $folder = ModuleBoundaries::modules()[$key]['folder'];

    expect(ModuleBoundaries::namespaceOf($folder))
        ->not->toUse($forbidden);
})->with('modules');

arch('rule 3: modules use only the public surface of their dependencies', function (string $key) {
    $forbidden = forbiddenNamespacesFor($key, fn (?DependencyKind $kind, string $folder): array => match ($kind) {
        DependencyKind::Hard, DependencyKind::Guarded => ModuleBoundaries::namespacesOutside($folder, ModuleBoundaries::PUBLIC_NAMESPACES),
        default => [],
    });

    if ($forbidden === []) {
        $this->expectNotToPerformAssertions();

        return;
    }

    $folder = ModuleBoundaries::modules()[$key]['folder'];

    expect(ModuleBoundaries::namespaceOf($folder))
        ->not->toUse($forbidden);
})->with('modules');

arch('rule 4: the shared kernel uses only the public surface of Platform', function () {
    $forbidden = [];

    foreach (ModuleBoundaries::folders() as $folder) {
        $isPlatform = $folder === ModuleBoundaries::modules()[ModuleBoundaries::PLATFORM_KEY]['folder'];

        $forbidden = [
            ...$forbidden,
            ...($isPlatform
                ? ModuleBoundaries::namespacesOutside($folder, ModuleBoundaries::PUBLIC_NAMESPACES)
                : [ModuleBoundaries::namespaceOf($folder)]),
        ];
    }

    expect(ModuleBoundaries::SHARED_KERNEL_NAMESPACES)->not->toUse($forbidden);
});
