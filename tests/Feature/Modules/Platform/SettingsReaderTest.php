<?php

use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DateFormat;
use App\Modules\Platform\Enums\TimeFormat;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Queries\SettingsReader;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('reads every Platform group with its generic defaults when nothing is stored', function () {
    $settings = app(Settings::class);

    $brand = $settings->get(BrandSettings::class);
    $business = $settings->get(BusinessSettings::class);
    $regional = $settings->get(RegionalSettings::class);
    $email = $settings->get(EmailSettings::class);

    expect($brand)->toBeInstanceOf(BrandSettings::class)
        ->and($brand->display_name)->toBeNull()
        ->and($brand->logo_path)->toBeNull()
        ->and($brand->pwa_icon_paths)->toBe([])
        ->and($brand->primary_colour)->toBe('#171717')
        ->and($brand->accent_colour)->toBe('#C5F56B');
    expect($business->legal_name)->toBeNull()
        ->and($business->identifiers)->toBe([])
        ->and($business->address['lines'])->toBe([]);
    expect($regional->locale)->toBe('en')
        ->and($regional->timezone)->toBe('UTC')
        ->and($regional->currency)->toBeNull()
        ->and($regional->date_format)->toBe(DateFormat::YearMonthDay)
        ->and($regional->time_format)->toBe(TimeFormat::TwentyFourHour)
        ->and($regional->week_starts_on)->toBe(1)
        ->and($regional->business_days)->toBe([1, 2, 3, 4, 5]);
    expect($email->from_name)->toBeNull()
        ->and($email->reply_to)->toBeNull();
});

it('merges stored values over the defaults and ignores keys the group no longer knows', function () {
    Setting::factory()->forGroup(RegionalSettings::class, [
        'locale' => 'en-AU',
        'currency' => 'AUD',
        'date_format' => 'DD/MM/YYYY',
        'retired_key' => 'left over by an old release',
    ])->create();

    $regional = app(Settings::class)->get(RegionalSettings::class);

    expect($regional->locale)->toBe('en-AU')
        ->and($regional->currency)->toBe('AUD')
        ->and($regional->date_format)->toBe(DateFormat::DayMonthYear)
        ->and($regional->timezone)->toBe('UTC')
        ->and($regional->toArray())->not->toHaveKey('retired_key');
});

it('reads a stored value of the wrong type as the default instead of failing', function () {
    Setting::factory()->forGroup(RegionalSettings::class, [
        'week_starts_on' => 'monday',
        'date_format' => 'D M Y',
        'business_days' => 'weekdays',
    ])->create();

    $regional = app(Settings::class)->get(RegionalSettings::class);

    expect($regional->week_starts_on)->toBe(1)
        ->and($regional->date_format)->toBe(DateFormat::YearMonthDay)
        ->and($regional->business_days)->toBe([]);
});

it('loads all groups with one query and serves later requests from the cache', function () {
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();
    Setting::factory()->forGroup(RegionalSettings::class, ['locale' => 'en-GB'])->create();
    DB::enableQueryLog();

    app(Settings::class)->get(BrandSettings::class);
    app(Settings::class)->get(RegionalSettings::class);
    $firstRequestQueries = count(DB::getQueryLog());
    app()->forgetScopedInstances();
    DB::flushQueryLog();
    $brand = app(Settings::class)->get(BrandSettings::class);

    expect($firstRequestQueries)->toBe(1)
        ->and(DB::getQueryLog())->toBe([])
        ->and($brand->display_name)->toBe('Northwind Services')
        ->and(Cache::get(SettingsReader::CACHE_KEY)['payloads'])->toHaveKeys(['platform.brand', 'platform.regional']);
});

it('keeps serving the cached value until the cache is forgotten', function () {
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();
    app(Settings::class)->get(BrandSettings::class);
    Setting::query()->where('group', 'platform.brand')->update(['payload' => json_encode(['display_name' => 'Changed Behind The Cache'])]);
    app()->forgetScopedInstances();

    $cached = app(Settings::class)->get(BrandSettings::class)->display_name;
    app(Settings::class)->forget();
    $fresh = app(Settings::class)->get(BrandSettings::class)->display_name;

    expect($cached)->toBe('Northwind Services')
        ->and($fresh)->toBe('Changed Behind The Cache');
});

it('never caches values read inside a transaction that rolls back', function () {
    try {
        DB::transaction(function (): void {
            Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Never Committed'])->create();
            expect(app(Settings::class)->get(BrandSettings::class)->display_name)->toBe('Never Committed');

            throw new RuntimeException('A later step failed.');
        });
    } catch (RuntimeException) {
    }

    $sameRequest = app(Settings::class)->get(BrandSettings::class)->display_name;
    app()->forgetScopedInstances();
    $nextRequest = app(Settings::class)->get(BrandSettings::class)->display_name;

    expect($sameRequest)->toBeNull()
        ->and($nextRequest)->toBeNull()
        ->and(Cache::get(SettingsReader::CACHE_KEY)['payloads'] ?? [])->not->toHaveKey('platform.brand');
});

it('caches values read inside a transaction once it commits', function () {
    DB::transaction(function (): void {
        Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();
        app(Settings::class)->get(BrandSettings::class);

        expect(Cache::has(SettingsReader::CACHE_KEY))->toBeFalse();
    });

    expect(Cache::get(SettingsReader::CACHE_KEY)['payloads']['platform.brand']['display_name'] ?? null)->toBe('Northwind Services');
});

it('does not keep values loaded before another process saved a change', function () {
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Old Name'])->create();
    $changedMeanwhile = false;
    DB::listen(function (QueryExecuted $query) use (&$changedMeanwhile): void {
        if ($changedMeanwhile || ! str_contains($query->sql, sqlInDialect('from "settings"')) || str_contains($query->sql, 'for update')) {
            return;
        }

        $changedMeanwhile = true;
        app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'New Name']);
    });

    $racingRead = app(SettingsReader::class)->get(BrandSettings::class)->display_name;
    app()->forgetScopedInstances();
    $nextRequest = app(Settings::class)->get(BrandSettings::class)->display_name;

    expect($changedMeanwhile)->toBeTrue()
        ->and($racingRead)->toBe('Old Name')
        ->and($nextRequest)->toBe('New Name');
});

it('ignores a cached payload written under an older version', function () {
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();
    Cache::forever(SettingsReader::VERSION_KEY, 'current');
    Cache::forever(SettingsReader::CACHE_KEY, ['version' => 'older', 'payloads' => ['platform.brand' => ['display_name' => 'Stale Name']]]);

    $brand = app(Settings::class)->get(BrandSettings::class);

    expect($brand->display_name)->toBe('Northwind Services');
});

it('reads defaults without caching them before the settings table exists', function () {
    Schema::drop('settings');

    $brand = app(Settings::class)->get(BrandSettings::class);

    expect($brand->display_name)->toBeNull()
        ->and(Cache::has(SettingsReader::CACHE_KEY))->toBeFalse();
});

it('falls back to APP_NAME for the brand name only while no display name is set', function () {
    config(['platform.fallback_app_name' => 'Starter Name From Env']);

    $fallback = app(Settings::class)->get(BrandSettings::class)->name();
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Northwind Services'])->create();
    app(Settings::class)->forget();
    $branded = app(Settings::class)->get(BrandSettings::class)->name();

    expect($fallback)->toBe('Starter Name From Env')
        ->and($branded)->toBe('Northwind Services');
});

it('keeps APP_NAME aside before the brand replaces the app name', function () {
    expect(config(BrandSettings::FALLBACK_NAME_CONFIG_KEY))->toBe(config('app.name'));
});

it('lists only the business identifiers marked for documents', function () {
    Setting::factory()->forGroup(BusinessSettings::class, ['identifiers' => [
        ['label' => 'Company number', 'value' => '0123456', 'show_on_documents' => true],
        ['label' => 'Internal supplier code', 'value' => 'SUP-77', 'show_on_documents' => false],
    ]])->create();

    $identifiers = app(Settings::class)->get(BusinessSettings::class)->documentIdentifiers();

    expect($identifiers)->toBe([
        ['label' => 'Company number', 'value' => '0123456', 'show_on_documents' => true],
    ]);
});
