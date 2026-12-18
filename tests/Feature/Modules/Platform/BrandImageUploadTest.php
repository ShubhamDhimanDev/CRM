<?php

use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Models\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Brand logo and icon uploads (DES-0002 S8 and "Images", TASK-0022).
*/

beforeEach(function () {
    config(['filesystems.brand_disk' => 'brand-testing']);
    Storage::fake('brand-testing');
});

/**
 * An upload whose type is detected from its contents, as for a real upload
 * (Laravel's fake files report the type of their name).
 */
function brandUploadWithContents(string $name, string $contents): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'brand');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, null, null, true);
}

function savedBrandSettings(): BrandSettings
{
    app()->forgetScopedInstances();

    return app(Settings::class)->get(BrandSettings::class);
}

/**
 * The width and height of a stored image.
 *
 * @return array{int, int}
 */
function storedBrandImageSize(string $path): array
{
    $size = getimagesizefromstring((string) Storage::disk('brand-testing')->get($path));

    return [$size[0] ?? 0, $size[1] ?? 0];
}

it('stores a logo on the brand disk under its content hash and audits the settings change', function () {
    $admin = adminUser();
    $logo = UploadedFile::fake()->image('northwind-logo.png', 600, 200);
    $expectedPath = 'brand/'.hash('sha256', $logo->getContent()).'.png';

    $response = $this->actingAs($admin)->from('/admin/platform/settings/brand')
        ->post(route('platform.brand_images.store', 'logo'), ['file' => $logo]);

    $response->assertRedirect('/admin/platform/settings/brand');
    Storage::disk('brand-testing')->assertExists($expectedPath);
    expect(savedBrandSettings()->logo_path)->toBe($expectedPath);

    $entry = AuditLog::query()->sole();
    expect($entry->event)->toBe(UpdateSettings::AUDIT_EVENT)
        ->and($entry->actor_id)->toBe($admin->id)
        ->and($entry->diff)->toBe(['before' => ['logo_path' => null], 'after' => ['logo_path' => $expectedPath]]);
});

it('stores the dark-mode logo in its own setting', function () {
    $logo = UploadedFile::fake()->image('logo-dark.webp', 600, 200);

    $this->actingAs(adminUser())->post(route('platform.brand_images.store', 'logo_dark'), ['file' => $logo])->assertRedirect();

    expect(savedBrandSettings()->logo_dark_path)->toBe('brand/'.hash('sha256', $logo->getContent()).'.webp')
        ->and(savedBrandSettings()->logo_path)->toBeNull();
});

it('generates the favicon and the PWA icons from the square icon', function () {
    $this->actingAs(adminUser())
        ->post(route('platform.brand_images.store', 'icon'), ['file' => UploadedFile::fake()->image('icon.jpg', 1024, 1024)])
        ->assertRedirect();

    $brand = savedBrandSettings();
    expect($brand->icon_path)->toEndWith('.jpg')
        ->and(storedBrandImageSize((string) $brand->favicon_path))->toBe([48, 48])
        ->and(array_keys($brand->pwa_icon_paths))->toBe([180, 192, 512])
        ->and(array_map(storedBrandImageSize(...), $brand->pwa_icon_paths))->toBe([180 => [180, 180], 192 => [192, 192], 512 => [512, 512]]);
    Storage::disk('brand-testing')->assertExists($brand->imagePaths());
});

it('deletes the replaced file after a new logo is saved', function () {
    $admin = adminUser();
    $this->actingAs($admin)->post(route('platform.brand_images.store', 'logo'), ['file' => UploadedFile::fake()->image('old.png', 300, 100)]);
    $oldPath = (string) savedBrandSettings()->logo_path;

    $this->actingAs($admin)->post(route('platform.brand_images.store', 'logo'), ['file' => UploadedFile::fake()->image('new.png', 400, 100)]);

    Storage::disk('brand-testing')->assertMissing($oldPath);
    Storage::disk('brand-testing')->assertExists((string) savedBrandSettings()->logo_path);
});

it('keeps a file that another brand image still uses', function () {
    $admin = adminUser();
    $logo = UploadedFile::fake()->image('logo.png', 300, 100);
    $this->actingAs($admin)->post(route('platform.brand_images.store', 'logo'), ['file' => $logo]);
    $this->actingAs($admin)->post(route('platform.brand_images.store', 'logo_dark'), ['file' => $logo]);
    $sharedPath = (string) savedBrandSettings()->logo_path;

    $this->actingAs($admin)->post(route('platform.brand_images.store', 'logo'), ['file' => UploadedFile::fake()->image('new.png', 400, 100)]);

    expect(savedBrandSettings()->logo_dark_path)->toBe($sharedPath);
    Storage::disk('brand-testing')->assertExists($sharedPath);
});

it('removes the icon with the icons generated from it', function () {
    $admin = adminUser();
    $this->actingAs($admin)->post(route('platform.brand_images.store', 'icon'), ['file' => UploadedFile::fake()->image('icon.png', 512, 512)]);
    $paths = savedBrandSettings()->imagePaths();

    $this->actingAs($admin)->delete(route('platform.brand_images.destroy', 'icon'))->assertRedirect();

    $brand = savedBrandSettings();
    expect($brand->icon_path)->toBeNull()
        ->and($brand->favicon_path)->toBeNull()
        ->and($brand->pwa_icon_paths)->toBe([]);
    Storage::disk('brand-testing')->assertMissing($paths);
});

it('refuses uploads and removals without the settings permission', function (string $method) {
    $user = userWithPermissions(['platform.user.view']);
    $request = $method === 'post'
        ? fn () => $this->actingAs($user)->post(route('platform.brand_images.store', 'logo'), ['file' => UploadedFile::fake()->image('logo.png', 300, 100)])
        : fn () => $this->actingAs($user)->delete(route('platform.brand_images.destroy', 'logo'));

    $request()->assertForbidden();

    expect(Storage::disk('brand-testing')->allFiles())->toBe([])
        ->and(AuditLog::query()->count())->toBe(0);
})->with(['upload' => 'post', 'removal' => 'delete']);

it('sends guests to the sign-in page', function () {
    $this->post(route('platform.brand_images.store', 'logo'), ['file' => UploadedFile::fake()->image('logo.png')])
        ->assertRedirect(route('login'));
});

it('returns 404 for an unknown brand image', function () {
    $this->actingAs(adminUser())
        ->post('/admin/platform/settings/brand/images/banner', ['file' => UploadedFile::fake()->image('banner.png')])
        ->assertNotFound();
});

it('refuses files that are not PNG, WebP or JPEG images', function (Closure $file, string $message) {
    $response = $this->actingAs(adminUser())->post(route('platform.brand_images.store', 'logo'), ['file' => $file()]);

    $response->assertSessionHasErrors(['file' => $message]);
    expect(Storage::disk('brand-testing')->allFiles())->toBe([])
        ->and(savedBrandSettings()->logo_path)->toBeNull();
})->with([
    'an SVG (it can carry script)' => [fn () => brandUploadWithContents('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), 'The logo field must be an image.'],
    'a GIF' => [fn () => UploadedFile::fake()->image('logo.gif', 300, 100), 'The logo field must be a file of type: png, webp, jpg, jpeg.'],
    'a PDF named .png' => [fn () => brandUploadWithContents('logo.png', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n"), 'The logo field must be an image.'],
    'a file over 2 MB' => [fn () => UploadedFile::fake()->image('logo.png', 300, 100)->size(2049), 'The logo field must not be greater than 2048 kilobytes.'],
    'no file' => [fn () => null, 'The logo field is required.'],
]);

it('refuses an icon that is not square or is smaller than 512 px', function (int $width, int $height) {
    $response = $this->actingAs(adminUser())
        ->post(route('platform.brand_images.store', 'icon'), ['file' => UploadedFile::fake()->image('icon.png', $width, $height)]);

    $response->assertSessionHasErrors(['file' => 'The icon must be a square image from 512 to 2048 pixels wide.']);
    expect(savedBrandSettings()->icon_path)->toBeNull();
})->with([
    'not square' => [800, 600],
    'too small' => [256, 256],
    'too large' => [2560, 2560],
]);
