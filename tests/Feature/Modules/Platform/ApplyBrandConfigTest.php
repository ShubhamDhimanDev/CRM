<?php

use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;
use Inertia\Testing\AssertableInertia;

class CaptureBrandConfigInJob implements ShouldQueue
{
    use Queueable;

    /**
     * @var array{app_name: mixed, from_name: mixed, locale: string}|null
     */
    public static ?array $seen = null;

    public function handle(): void
    {
        self::$seen = [
            'app_name' => config('app.name'),
            'from_name' => config('mail.from.name'),
            'locale' => App::getLocale(),
        ];
    }
}

beforeEach(function () {
    CaptureBrandConfigInJob::$seen = null;
});

it('keeps APP_NAME as the app name while no brand name is set', function () {
    config(['platform.fallback_app_name' => 'Starter Name From Env', 'app.name' => 'Starter Name From Env']);

    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('brand.name', 'Starter Name From Env'));
    expect(config('mail.from.name'))->toBe('Starter Name From Env');
});

it('shows a changed brand on the next request', function () {
    $this->get(route('home'))->assertOk();

    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Northwind Services']);
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('brand.name', 'Northwind Services'));
});

it('applies the sender name, reply-to and locale from settings', function () {
    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Northwind Services']);
    app(UpdateSettings::class)->handle(null, EmailSettings::class, ['from_name' => 'Northwind Bookings', 'reply_to' => 'bookings@example.test']);
    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['locale' => 'en-AU']);

    $this->get(route('home'))->assertOk();

    expect(config('app.name'))->toBe('Northwind Services')
        ->and(config('mail.from.name'))->toBe('Northwind Bookings')
        ->and(config('mail.reply_to'))->toBe(['address' => 'bookings@example.test', 'name' => 'Northwind Bookings'])
        ->and(App::getLocale())->toBe('en-AU');
});

it('uses the brand name as the sender name when the email group has none', function () {
    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Northwind Services']);

    $this->get(route('home'))->assertOk();

    expect(config('mail.from.name'))->toBe('Northwind Services')
        ->and(config('mail.reply_to'))->toBeNull();
});

it('applies the current brand before a queued job runs on a worker', function () {
    config(['queue.default' => 'database']);
    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Northwind Services']);
    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['locale' => 'en-GB']);
    config(['app.name' => 'Stale Name', 'mail.from.name' => 'Stale Name']);
    App::setLocale('en');
    CaptureBrandConfigInJob::dispatch();

    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->assertSuccessful();

    expect(CaptureBrandConfigInJob::$seen)->toBe([
        'app_name' => 'Northwind Services',
        'from_name' => 'Northwind Services',
        'locale' => 'en-GB',
    ]);
});
