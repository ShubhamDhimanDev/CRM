<?php

use App\Models\User;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
| Brand delivery to every page (DES-0002 "Branding delivery to the
| frontend", TASK-0022): the shared `brand` prop and the root view's
| favicon, title and theme tokens.
*/

beforeEach(function () {
    config(['filesystems.brand_disk' => 'brand-testing']);
    Storage::fake('brand-testing');
});

it('shares the brand with guests, falling back to no images and the default colours', function () {
    config(['platform.fallback_app_name' => 'Starter Name From Env']);

    $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('brand.name', 'Starter Name From Env')
        ->where('brand.logoUrl', null)
        ->where('brand.logoDarkUrl', null)
        ->where('brand.iconUrl', null)
        ->where('brand.faviconUrl', null)
        ->where('brand.appleTouchIconUrl', null)
        ->where('brand.colours', ['primary' => '#171717', 'primaryDark' => null, 'accent' => '#C5F56B'])
        ->where('brand.themeCss', 'html:root{--brand-accent:#C5F56B;--brand-accent-foreground:#000000;}')
        ->missing('name'));
});

it('shares the saved name, image URLs on the brand disk and colours with signed-in pages', function () {
    app(UpdateSettings::class)->handle(null, BrandSettings::class, [
        'display_name' => 'Northwind Services',
        'logo_path' => 'brand/logo.png',
        'logo_dark_path' => 'brand/logo-dark.png',
        'icon_path' => 'brand/icon.png',
        'favicon_path' => 'brand/favicon.png',
        'pwa_icon_paths' => [180 => 'brand/icon-180.png', 192 => 'brand/icon-192.png', 512 => 'brand/icon-512.png'],
        'primary_colour' => '#0F766E',
        'primary_colour_dark' => '#5EEAD4',
        'accent_colour' => '#F59E0B',
    ]);
    $disk = Storage::disk('brand-testing');

    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('brand.name', 'Northwind Services')
        ->where('brand.logoUrl', $disk->url('brand/logo.png'))
        ->where('brand.logoDarkUrl', $disk->url('brand/logo-dark.png'))
        ->where('brand.iconUrl', $disk->url('brand/icon-192.png'))
        ->where('brand.faviconUrl', $disk->url('brand/favicon.png'))
        ->where('brand.appleTouchIconUrl', $disk->url('brand/icon-180.png'))
        ->where('brand.colours', ['primary' => '#0F766E', 'primaryDark' => '#5EEAD4', 'accent' => '#F59E0B']));
});

it('renders the saved colours as theme tokens in the root view, with no rebuild', function () {
    $this->get(route('home'))->assertOk()->assertDontSee('--primary:', false);

    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['primary_colour' => '#0F766E', 'primary_colour_dark' => '#5EEAD4']);

    $this->get(route('home'))->assertOk()
        ->assertSee('<style id="brand-tokens">html:root{--primary:#0F766E;--primary-foreground:#FFFFFF;--ring:#0F766E;--sidebar-primary:#0F766E;--sidebar-primary-foreground:#FFFFFF;--chart-1:#0F766E;--brand-accent:#C5F56B;--brand-accent-foreground:#000000;}', false)
        ->assertSee('html.dark:root{--primary:#5EEAD4;--primary-foreground:#000000;', false)
        ->assertSee('<meta name="theme-color" content="#0F766E">', false);
});

it('uses the light primary colour in dark mode while no dark-mode colour is set', function () {
    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['primary_colour' => '#FDE047']);

    $this->get(route('home'))->assertOk()
        ->assertSee('html.dark:root{--primary:#FDE047;--primary-foreground:#000000;', false);
});

it('links the brand favicon and apple-touch icon in the root view, else the starter files', function () {
    $this->get(route('home'))->assertOk()
        ->assertSee('<link rel="icon" href="/favicon.ico" sizes="any">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false);

    app(UpdateSettings::class)->handle(null, BrandSettings::class, [
        'favicon_path' => 'brand/favicon.png',
        'pwa_icon_paths' => [180 => 'brand/icon-180.png'],
    ]);
    $disk = Storage::disk('brand-testing');

    $this->get(route('home'))->assertOk()
        ->assertSee('<link rel="icon" href="'.$disk->url('brand/favicon.png').'" type="image/png">', false)
        ->assertSee('<link rel="apple-touch-icon" href="'.$disk->url('brand/icon-180.png').'">', false)
        ->assertDontSee('/favicon.ico', false);
});

it('escapes the brand name in the page title', function () {
    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Acme</title><script>alert(1)</script>']);

    $this->get(route('home'))->assertOk()
        ->assertSee('<title>Acme&lt;/title&gt;&lt;script&gt;alert(1)&lt;/script&gt;</title>', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('refuses brand colours that are not #RRGGBB', function (string $colour) {
    expect(fn () => app(UpdateSettings::class)->handle(null, BrandSettings::class, ['primary_colour' => $colour]))
        ->toThrow(ValidationException::class, 'The primary colour field format is invalid.');

    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('brand.colours.primary', '#171717'));
})->with([
    'a name' => 'red',
    'three digits' => '#FFF',
    'a CSS break-out' => '#000000;}body{display:none',
    'an HTML break-out' => '#000000</style><script>alert(1)</script>',
    'a trailing newline' => "#0F766E\n",
]);

it('never renders a stored colour that is not #RRGGBB into the root view', function () {
    Setting::factory()->forGroup(BrandSettings::class, [
        'primary_colour' => '#000000}</style><script>alert(1)</script>',
        'accent_colour' => 'url(javascript:alert(1))',
    ])->create();

    $this->get(route('home'))->assertOk()
        ->assertSee('<style id="brand-tokens">html:root{--brand-accent:#C5F56B;--brand-accent-foreground:#000000;}</style>', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('javascript:', false);
});
