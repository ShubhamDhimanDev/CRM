<?php

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use Tests\Unit\Architecture\ModuleBoundaries;

dataset('module folders', fn (): array => ModuleBoundaries::folders());

/**
 * The module providers listed in bootstrap/providers.php, in order.
 *
 * @return list<class-string>
 */
function registeredModuleProviders(): array
{
    /** @var list<class-string> $providers */
    $providers = require ModuleBoundaries::basePath('bootstrap'.DIRECTORY_SEPARATOR.'providers.php');

    return array_values(array_filter(
        $providers,
        fn (string $provider): bool => str_starts_with($provider, ModuleBoundaries::MODULES_NAMESPACE),
    ));
}

arch('every module declares itself in a definition class keyed by its lower-case name', function (string $folder) {
    $class = ModuleBoundaries::definitionClass($folder);

    expect(is_subclass_of($class, ModuleDefinition::class))
        ->toBeTrue("Module [{$folder}] needs a {$class} class that implements ".ModuleDefinition::class.'.');

    /** @var class-string<ModuleDefinition> $class */
    expect($class::key())->toBe(mb_strtolower($folder));
})->with('module folders');

arch('every module provider is registered in bootstrap/providers.php', function (string $folder) {
    expect(registeredModuleProviders())
        ->toContain(ModuleBoundaries::namespaceOf($folder).'Providers\\'.$folder.'ServiceProvider');
})->with('module folders');

arch('the Platform provider is registered before every other module provider', function () {
    expect(registeredModuleProviders()[0] ?? null)->toBe(PlatformServiceProvider::class);
});
