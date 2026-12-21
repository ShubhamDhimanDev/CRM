<?php

use App\Modules\Platform\Actions\ApplyPack;
use App\Modules\Platform\Actions\CreateRole;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Actions\SyncPermissions;
use App\Modules\Platform\Actions\UpdateCustomField;
use App\Modules\Platform\Actions\UpdateRole;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PackRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\CustomFieldData;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\RecordType;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Database\PackSeeders\RolesSeeder;
use App\Modules\Platform\Enums\ActorType;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\InstalledPack;
use App\Modules\Platform\Models\PackRecord;
use App\Modules\Platform\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\CustomFieldFixtures;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\ServiceJob;
use Tests\Feature\Modules\Platform\Fixtures\CustomFields\Site;
use Tests\Feature\Modules\Platform\Fixtures\Packs\PackFixtures;

beforeEach(function () {
    CustomFieldFixtures::setUp();
    registerFixtureModules();
    app(SyncPermissions::class)->handle();
    PackFixtures::useRelease('v1');
});

afterEach(fn () => CustomFieldFixtures::tearDown());

/**
 * The outcome of every seeded item, keyed `<section>:<record key>`.
 *
 * @return array<string, string>
 */
function packOutcomes(): array
{
    return PackRecord::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (PackRecord $record): array => ["{$record->section}:{$record->record_key}" => $record->outcome->value])
        ->all();
}

/**
 * Every row a pack can touch, to prove a run changed nothing.
 *
 * @return array<string, mixed>
 */
function packState(): array
{
    return [
        'roles' => DB::table('roles')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        'settings' => DB::table('settings')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        'custom_fields' => DB::table('custom_fields')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        'pack_records' => DB::table('pack_records')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        'installed_packs' => DB::table('installed_packs')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all(),
        'audit_rows' => AuditLog::query()->count(),
    ];
}

it('seeds every section that has a seeder through the owning Actions', function () {
    $result = app(ApplyPack::class)->handle(PackFixtures::PACK);

    expect(Role::findByName('field_technician'))->label->toBe('Fitter')
        ->and(Role::findByName('estimator'))->label->toBe('Estimator')->is_system->toBeFalse()
        ->and(app(ModuleRegistry::class)->isEnabled('insights'))->toBeTrue()
        ->and(app(Settings::class)->get(RegionalSettings::class)->business_days)->toBe([1, 2, 3, 4, 5, 6])
        ->and(app(Settings::class)->get(BrandSettings::class)->accent_colour)->toBe('#FF5500')
        ->and(CustomField::query()->where('entity', ServiceJob::ALIAS)->sole())
        ->key->toBe('tyre_size')->group->toBe('Vehicle')->show_on_documents->toBeTrue()->created_by->toBeNull();

    expect(packOutcomes())->toBe([
        'roles:field_technician' => 'created',
        'roles:agent' => 'created',
        'roles:estimator' => 'created',
        'modules:insights' => 'created',
        'settings:platform.regional.business_days' => 'created',
        'settings:platform.brand.accent_colour' => 'created',
        'custom_fields:testing.service_job:tyre_size' => 'created',
    ]);

    expect(PackRecord::query()->where('record_key', 'estimator')->sole())
        ->record_type->toBe('platform.role')
        ->record_id->toBe(Role::findByName('estimator')->id)
        ->pack_version->toBe('1.0.0');

    expect(InstalledPack::query()->sole())->key->toBe(PackFixtures::PACK)->version->toBe('1.0.0')
        ->and($result->pendingSections())->toBe(['pipelines']);
});

it('reports items whose module or record type does not exist yet as pending, without a pack record', function () {
    $result = app(ApplyPack::class)->handle(PackFixtures::PACK);

    expect($result->pendingItems())->toBe([
        'modules: warehouse (the module does not exist yet)',
        'settings: warehouse.stock.low_threshold (its settings group is not registered yet)',
        'custom_fields: testing.vehicle:rego (record type [testing.vehicle] does not exist yet)',
    ])->and(PackRecord::query()->whereIn('record_key', ['warehouse', 'warehouse.stock.low_threshold', 'testing.vehicle:rego'])->exists())->toBeFalse();
});

it('seeds a pending item once the release that ships its dependency applies the pack again', function () {
    app(ApplyPack::class)->handle(PackFixtures::PACK);

    app(RecordTypeRegistry::class)->register(new RecordType('testing.vehicle', 'Vehicle', 'Vehicles', Site::class, customFields: true));
    app(ApplyPack::class)->handle(PackFixtures::PACK);

    expect(CustomField::query()->where('entity', 'testing.vehicle')->sole()->key)->toBe('rego')
        ->and(packOutcomes())->toHaveKey('custom_fields:testing.vehicle:rego', 'created');
});

it('records one system audit entry per section that changed', function () {
    app(ApplyPack::class)->handle(PackFixtures::PACK);

    $entries = AuditLog::query()->where('event', ApplyPack::AUDIT_EVENT)->orderBy('id')->get();

    expect($entries->pluck('context.section')->all())->toBe(['roles', 'modules', 'settings', 'custom_fields'])
        ->and($entries->pluck('actor_type')->unique()->all())->toBe([ActorType::System])
        ->and($entries->first()->context)->toMatchArray([
            'pack' => PackFixtures::PACK,
            'created' => ['field_technician', 'agent', 'estimator'],
            'adopted' => [],
        ]);
});

it('changes nothing when the same pack is applied again', function () {
    app(ApplyPack::class)->handle(PackFixtures::PACK);
    $before = packState();

    $result = app(ApplyPack::class)->handle(PackFixtures::PACK);

    expect(packState())->toBe($before)
        ->and($result->changedAnything())->toBeFalse();
});

it('adopts records an admin created or changed before the pack, even back to the default, and keeps them as they are', function () {
    $admin = adminUser();
    app(UpdateRole::class)->handle($admin, Role::findByName('field_technician'), new RoleData('field_technician', 'Technician'));
    app(SetModuleEnabled::class)->handle($admin, 'insights', true);
    app(SetModuleEnabled::class)->handle($admin, 'insights', false);
    app(UpdateSettings::class)->handle($admin, RegionalSettings::class, ['business_days' => [1, 2, 3, 4]]);
    app(UpdateSettings::class)->handle($admin, RegionalSettings::class, ['business_days' => [1, 2, 3, 4, 5]]);
    app(UpdateSettings::class)->handle($admin, BrandSettings::class, ['accent_colour' => '#000000']);
    CustomField::factory()->create(['entity' => ServiceJob::ALIAS, 'key' => 'tyre_size', 'label' => 'Size']);

    app(ApplyPack::class)->handle(PackFixtures::PACK);

    expect(Role::findByName('field_technician')->label)->toBe('Technician')
        ->and(app(ModuleRegistry::class)->isEnabled('insights'))->toBeFalse()
        ->and(app(Settings::class)->get(RegionalSettings::class)->business_days)->toBe([1, 2, 3, 4, 5])
        ->and(app(Settings::class)->get(BrandSettings::class)->accent_colour)->toBe('#000000')
        ->and(CustomField::query()->where('entity', ServiceJob::ALIAS)->sole()->label)->toBe('Size');

    expect(packOutcomes())->toMatchArray([
        'roles:field_technician' => 'adopted',
        'modules:insights' => 'adopted',
        'settings:platform.regional.business_days' => 'adopted',
        'settings:platform.brand.accent_colour' => 'adopted',
        'custom_fields:testing.service_job:tyre_size' => 'adopted',
    ]);
});

it('never updates or re-creates seeded items in a later pack release, and adds only its new items', function () {
    app(ApplyPack::class)->handle(PackFixtures::PACK);

    $admin = adminUser();
    $tyreSize = CustomField::query()->where('key', 'tyre_size')->sole();
    app(UpdateCustomField::class)->handle($admin, $tyreSize, new CustomFieldData(ServiceJob::ALIAS, 'tyre_size', 'Tyre', 'text', group: 'Vehicle', showOnDocuments: true));
    Role::findByName('estimator')->delete();

    PackFixtures::useRelease('v2');
    $result = app(ApplyPack::class)->handle(PackFixtures::PACK);

    expect(Role::findByName('field_technician')->label)->toBe('Fitter')
        ->and(Role::query()->where('name', 'estimator')->exists())->toBeFalse()
        ->and(Role::findByName('surveyor')->label)->toBe('Surveyor')
        ->and($tyreSize->fresh()->label)->toBe('Tyre')
        ->and(CustomField::query()->where('key', 'wheel_count')->sole()->type)->toBe('number')
        ->and($result->createdCount())->toBe(2)
        ->and(InstalledPack::query()->sole()->version)->toBe('1.1.0')
        ->and(PackRecord::query()->where('record_key', 'surveyor')->sole()->pack_version)->toBe('1.1.0');
});

it('validates every item before writing anything', function () {
    PackFixtures::useRelease('broken');
    $before = packState();

    expect(fn () => app(ApplyPack::class)->handle(PackFixtures::PACK))
        ->toThrow(InvalidArgumentException::class, 'custom_fields[0]')
        ->and(packState())->toBe($before);
});

it('refuses a pack that does not support the major of the code', function () {
    config(['crm.version' => '2.0.0']);

    expect(fn () => app(ApplyPack::class)->handle(PackFixtures::PACK))
        ->toThrow(InvalidArgumentException::class, 'does not support core major 2')
        ->and(PackRecord::query()->exists())->toBeFalse();
});

it('ships core packs that load and hold no generated data', function (string $pack) {
    $packs = new PackRegistry;
    $manifest = $packs->manifest($pack);
    $source = '';

    foreach (glob($manifest->directory.'/*.php') ?: [] as $file) {
        $source .= file_get_contents($file);
    }

    expect($manifest->supportsCoreMajor(1))->toBeTrue()
        ->and($source)->not->toContain('factory(')->not->toContain('fake(');

    foreach ($manifest->sections as $section) {
        expect($packs->items($manifest, $section))->toBeArray();
    }
})->with(['core', 'generic', 'mobile-service']);

it('refuses a second industry pack on the same install', function () {
    app(ApplyPack::class)->handle(PackFixtures::PACK);
    $before = packState();

    expect(fn () => app(ApplyPack::class)->handle('generic'))
        ->toThrow(InvalidArgumentException::class, 'already uses the pack [testing-shop]')
        ->and(packState())->toBe($before);
});

it('creates every custom field of the first pack once deals and catalogue items exist', function () {
    app(RecordTypeRegistry::class)->register(
        new RecordType('pipelines.deal', 'Deal', 'Deals', Site::class, customFields: true),
        new RecordType('catalogue.item', 'Item', 'Items', Site::class, customFields: true),
    );

    app(ApplyPack::class)->handle('mobile-service');

    $keysOf = fn (string $entity): array => CustomField::query()->where('entity', $entity)->orderBy('position')->pluck('key')->all();

    expect($keysOf('pipelines.deal'))->toBe(['vehicle_registration', 'vehicle_make', 'vehicle_model', 'tyre_size', 'quantity', 'urgency'])
        ->and($keysOf('catalogue.item'))->toBe(['brand', 'model', 'tyre_size', 'load_rating', 'speed_rating'])
        ->and(CustomField::query()->where('key', 'urgency')->sole()->options)->toHaveCount(3);
});

it('skips a role template whose new label another role uses, and keeps its starting label', function () {
    app(CreateRole::class)->handle(null, new RoleData('window_fitter', 'Fitter'));

    $result = app(ApplyPack::class)->handle(PackFixtures::PACK);

    expect(Role::findByName('field_technician')->label)->toBe('Field technician')
        ->and($result->pendingItems())->toContain('roles: field_technician (the label [Fitter] is already used by the role [window_fitter]; rename that role and run `php artisan crm:upgrade` again)')
        ->and(packOutcomes())->not->toHaveKey('roles:field_technician');
});

it('names both roles when a label is taken while the pack role is being created', function () {
    app(CreateRole::class)->handle(null, new RoleData('site_measurer', 'Surveyor'));

    expect(fn () => app(RolesSeeder::class)->create(['key' => 'surveyor', 'label' => 'Surveyor'], new PackContext(PackFixtures::PACK, '1.1.0')))
        ->toThrow(RuntimeException::class, 'The role [surveyor] cannot be seeded: the label [Surveyor] is already used by the role [site_measurer]');
});
