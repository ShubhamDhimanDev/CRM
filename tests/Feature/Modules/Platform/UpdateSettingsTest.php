<?php

use App\Models\User;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Events\SettingsUpdated;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

final class TestingWebhookSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public function __construct(
        public readonly ?string $endpoint,
        public readonly ?string $signing_secret,
    ) {}

    public static function group(): string
    {
        return 'testing.webhook';
    }

    public static function defaults(): array
    {
        return ['endpoint' => null, 'signing_secret' => null];
    }

    public static function rules(): array
    {
        return [
            'endpoint' => ['nullable', 'string', 'max:255'],
            'signing_secret' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function fromArray(array $values): static
    {
        return new self(self::nullableString($values['endpoint'] ?? null), self::nullableString($values['signing_secret'] ?? null));
    }

    public function toArray(): array
    {
        return ['endpoint' => $this->endpoint, 'signing_secret' => $this->signing_secret];
    }
}

it('saves the group and records one audit entry with the changed keys only', function () {
    $admin = User::factory()->create(['name' => 'Asha Patel', 'email' => 'asha@example.test']);
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Old Name', 'accent_colour' => '#2563EB'])->create();

    app(UpdateSettings::class)->handle($admin, BrandSettings::class, [
        'display_name' => 'Northwind Services',
        'accent_colour' => '#2563EB',
        'primary_colour' => '#0F766E',
    ]);

    $setting = Setting::query()->where('group', 'platform.brand')->sole();
    expect($setting->payload)->toMatchArray([
        'display_name' => 'Northwind Services',
        'primary_colour' => '#0F766E',
        'accent_colour' => '#2563EB',
        'logo_path' => null,
    ])->and($setting->updated_by)->toBe($admin->id);

    $entry = AuditLog::query()->sole();
    expect($entry->event)->toBe('platform.setting.updated')
        ->and($entry->actor_type)->toBe(ActorType::User)
        ->and($entry->actor_id)->toBe($admin->id)
        ->and($entry->subject_type)->toBe('platform.setting')
        ->and($entry->subject_id)->toBe($setting->id)
        ->and($entry->subject_label)->toBe('platform.brand')
        ->and($entry->diff)->toBe([
            'before' => ['display_name' => 'Old Name', 'primary_colour' => '#171717'],
            'after' => ['display_name' => 'Northwind Services', 'primary_colour' => '#0F766E'],
        ]);
});

it('creates the row on the first save and audits the change from the defaults', function () {
    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['locale' => 'en-AU', 'timezone' => 'Australia/Sydney']);

    expect(Setting::query()->where('group', 'platform.regional')->sole()->updated_by)->toBeNull()
        ->and(AuditLog::query()->sole()->diff)->toBe([
            'before' => ['locale' => 'en', 'timezone' => 'UTC'],
            'after' => ['locale' => 'en-AU', 'timezone' => 'Australia/Sydney'],
        ]);
});

it('makes the next read see the new value after commit and dispatches SettingsUpdated', function () {
    Event::fake([SettingsUpdated::class]);
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Old Name'])->create();
    expect(app(Settings::class)->get(BrandSettings::class)->display_name)->toBe('Old Name');
    app()->forgetScopedInstances();

    app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Northwind Services']);

    expect(app(Settings::class)->get(BrandSettings::class)->display_name)->toBe('Northwind Services');
    app()->forgetScopedInstances();
    expect(app(Settings::class)->get(BrandSettings::class)->display_name)->toBe('Northwind Services');
    Event::assertDispatchedOnce(SettingsUpdated::class, fn (SettingsUpdated $event): bool => $event->group === 'platform.brand'
        && $event->changedKeys === ['display_name']);
});

it('keeps serving the old value when the surrounding transaction rolls back', function () {
    Event::fake([SettingsUpdated::class]);
    Setting::factory()->forGroup(BrandSettings::class, ['display_name' => 'Old Name'])->create();
    app(Settings::class)->get(BrandSettings::class);

    try {
        DB::transaction(function (): void {
            app(UpdateSettings::class)->handle(null, BrandSettings::class, ['display_name' => 'Never Committed']);

            throw new RuntimeException('A later step failed.');
        });
    } catch (RuntimeException) {
    }

    expect(app(Settings::class)->get(BrandSettings::class)->display_name)->toBe('Old Name')
        ->and(Setting::query()->where('group', 'platform.brand')->sole()->payload['display_name'])->toBe('Old Name')
        ->and(AuditLog::query()->count())->toBe(0);
    Event::assertNotDispatched(SettingsUpdated::class);
});

it('writes, audits and dispatches nothing when no value changes', function () {
    Event::fake([SettingsUpdated::class]);
    Setting::factory()->forGroup(EmailSettings::class, ['reply_to' => 'help@example.test'])->create();
    $before = Setting::query()->sole()->updated_at;
    $this->travel(1)->minute();

    app(UpdateSettings::class)->handle(null, EmailSettings::class, ['reply_to' => 'help@example.test', 'unknown_key' => 'ignored']);

    expect(Setting::query()->sole()->updated_at->equalTo($before))->toBeTrue()
        ->and(AuditLog::query()->count())->toBe(0);
    Event::assertNotDispatched(SettingsUpdated::class);
});

it('audits labelled lists as whole values', function () {
    app(UpdateSettings::class)->handle(null, BusinessSettings::class, [
        'legal_name' => 'Northwind Services Pty Ltd',
        'identifiers' => [['label' => 'Company number', 'value' => '0123456', 'show_on_documents' => true]],
    ]);

    expect(AuditLog::query()->sole()->diff)->toBe([
        'before' => ['legal_name' => null, 'identifiers' => []],
        'after' => [
            'legal_name' => 'Northwind Services Pty Ltd',
            'identifiers' => [['label' => 'Company number', 'value' => '0123456', 'show_on_documents' => true]],
        ],
    ]);
});

it('redacts secret-looking keys of any settings group in the audit diff', function () {
    app(UpdateSettings::class)->handle(null, TestingWebhookSettings::class, [
        'endpoint' => 'https://hooks.example.test/in',
        'signing_secret' => 'whsec_live_value',
    ]);

    expect(AuditLog::query()->sole()->diff)->toBe([
        'before' => ['endpoint' => null, 'signing_secret' => RecordAudit::REDACTED],
        'after' => ['endpoint' => 'https://hooks.example.test/in', 'signing_secret' => RecordAudit::REDACTED],
    ]);
});

it('accepts values at the length limits', function (string $group, array $values) {
    $saved = app(UpdateSettings::class)->handle(null, $group, $values);

    expect($saved->toArray())->toMatchArray($values);
})->with([
    'brand name of 60 characters' => [BrandSettings::class, ['display_name' => str_repeat('n', 60)]],
    'business legal name of 255 characters' => [BusinessSettings::class, ['legal_name' => str_repeat('l', 255)]],
    'ten business identifiers' => [BusinessSettings::class, ['identifiers' => array_fill(0, 10, ['label' => str_repeat('a', 50), 'value' => str_repeat('v', 100), 'show_on_documents' => true])]],
    'sender name of 100 characters' => [EmailSettings::class, ['from_name' => str_repeat('f', 100)]],
    'email footer of 1000 characters' => [EmailSettings::class, ['footer_text' => str_repeat('t', 1000)]],
    'a three-digit currency and Saturday week start' => [RegionalSettings::class, ['currency' => 'KWD', 'week_starts_on' => 6, 'business_days' => [1, 2, 3, 4, 5, 6, 7]]],
]);

it('rejects invalid values and writes nothing', function (string $group, array $values, string $errorKey) {
    Event::fake([SettingsUpdated::class]);

    expect(fn () => app(UpdateSettings::class)->handle(null, $group, $values))
        ->toThrow(function (ValidationException $exception) use ($errorKey): void {
            expect($exception->errors())->toHaveKey($errorKey);
        });

    expect(Setting::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
    Event::assertNotDispatched(SettingsUpdated::class);
})->with([
    'brand name over 60 characters' => [BrandSettings::class, ['display_name' => str_repeat('n', 61)], 'display_name'],
    'colour that is not #RRGGBB' => [BrandSettings::class, ['primary_colour' => 'teal'], 'primary_colour'],
    'logo path outside the brand folder' => [BrandSettings::class, ['logo_path' => '../.env'], 'logo_path'],
    'SVG logo' => [BrandSettings::class, ['logo_path' => 'brand/abc123.svg'], 'logo_path'],
    'icon of an unknown size' => [BrandSettings::class, ['pwa_icon_paths' => [64 => 'brand/abc.png']], 'pwa_icon_paths'],
    'legal name over 255 characters' => [BusinessSettings::class, ['legal_name' => str_repeat('l', 256)], 'legal_name'],
    'eleven business identifiers' => [BusinessSettings::class, ['identifiers' => array_fill(0, 11, ['label' => 'Tax id', 'value' => '1', 'show_on_documents' => true])], 'identifiers'],
    'identifier label over 50 characters' => [BusinessSettings::class, ['identifiers' => [['label' => str_repeat('a', 51), 'value' => '1', 'show_on_documents' => true]]], 'identifiers.0.label'],
    'identifier value over 100 characters' => [BusinessSettings::class, ['identifiers' => [['label' => 'Tax id', 'value' => str_repeat('v', 101), 'show_on_documents' => true]]], 'identifiers.0.value'],
    'lower-case country code' => [BusinessSettings::class, ['address' => ['lines' => [], 'locality' => null, 'region' => null, 'postcode' => null, 'country' => 'au']], 'address.country'],
    'unknown locale' => [RegionalSettings::class, ['locale' => 'xx-QQ'], 'locale'],
    'unknown timezone' => [RegionalSettings::class, ['timezone' => 'Mars/Olympus_Mons'], 'timezone'],
    'unknown currency' => [RegionalSettings::class, ['currency' => 'ABC'], 'currency'],
    'unknown date format' => [RegionalSettings::class, ['date_format' => 'D M Y'], 'date_format'],
    'week start outside 0-6' => [RegionalSettings::class, ['week_starts_on' => 7], 'week_starts_on'],
    'no business days' => [RegionalSettings::class, ['business_days' => []], 'business_days'],
    'business day outside 1-7' => [RegionalSettings::class, ['business_days' => [0]], 'business_days.0'],
    'sender name over 100 characters' => [EmailSettings::class, ['from_name' => str_repeat('f', 101)], 'from_name'],
    'reply-to that is not an email' => [EmailSettings::class, ['reply_to' => 'not-an-email'], 'reply_to'],
]);
