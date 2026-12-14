<?php

use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Database\Factories\SettingFactory;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Providers\PlatformServiceProvider;
use App\Modules\Platform\Queries\SettingsReader;
use Tests\Unit\Architecture\ModuleBoundaries;

/*
|--------------------------------------------------------------------------
| Settings access (DES-0002 "Settings classes and service")
|--------------------------------------------------------------------------
|
| Brand values are read only through Contracts\Settings; the framework's
| app name is read once, by the Platform provider, to keep APP_NAME as the
| fallback. Settings rows are written only by Actions\UpdateSettings.
|
*/

arch('settings rows are used only by the reader and the audited writer', function () {
    expect(Setting::class)->toOnlyBeUsedIn([
        UpdateSettings::class,
        SettingsReader::class,
        SettingFactory::class,
        PlatformServiceProvider::class,
    ]);
});

test('module code reads no brand value from config()', function () {
    $pattern = '/(config\(\s*|config\(\)\s*->\s*\w+\(\s*|Config::\w+\(\s*)[\'"](app\.name|mail\.from\.name|mail\.reply_to)[\'"]/';
    $allowed = [ModuleBoundaries::basePath('app/Modules/Platform/Providers/PlatformServiceProvider.php')];
    $offenders = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ModuleBoundaries::basePath('app/Modules'), FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        if ($file->getExtension() !== 'php' || in_array($path, str_replace('\\', '/', $allowed), true)) {
            continue;
        }

        if (preg_match($pattern, (string) file_get_contents($path)) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});
