<?php

use App\Models\User;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\CustomField;
use App\Modules\Platform\Models\Team;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;

const USE_ASSISTANT = 'assistant.connection.use';

beforeEach(function () {
    useSigningKeys();
});

/** Calls a tool over HTTP as Claude does. */
function callTool(User $user, string $tool, array $arguments = []): TestResponse
{
    Passport::actingAs($user);

    return test()->postJson('/mcp', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => $tool, 'arguments' => (object) $arguments],
    ])->assertOk();
}

/** What a successful call returned. */
function toolData(TestResponse $response): array
{
    expect($response->json('result.isError'))->toBeFalse($response->json('result.content.0.text') ?? $response->content());

    return json_decode($response->json('result.content.0.text'), true) ?? ['message' => $response->json('result.content.0.text')];
}

function toolError(TestResponse $response): string
{
    expect($response->json('result.isError'))->toBeTrue($response->content());

    return $response->json('result.content.0.text');
}

test('an owner reads and saves a settings section, and the audit log names claude', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $section = ['module' => 'platform', 'section' => 'business'];

    toolData(callTool($owner, 'change-admin', ['action' => 'admin.settings.update', 'parameters' => $section, 'fields' => ['legal_name' => 'Tiro Pty Ltd']]));

    expect(app(Settings::class)->get(BusinessSettings::class)->legal_name)->toBe('Tiro Pty Ltd')
        ->and(toolData(callTool($owner, 'read-admin', ['action' => 'admin.settings.edit', 'parameters' => $section, 'only' => ['values']])))
        ->toHaveKey('values.legal_name', 'Tiro Pty Ltd')
        ->toHaveCount(1);

    $entry = AuditLog::query()->latest('id')->first();

    expect($entry->source)->toBe(AuditSource::Assistant)
        ->and($entry->actor_id)->toBe($owner->id);
});

test('every list and settings section can be read', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $list = toolData(callTool($owner, 'list-admin-actions'));

    foreach ($list['settings_sections'] as $section) {
        expect(toolData(callTool($owner, 'read-admin', ['action' => 'admin.settings.edit', 'parameters' => $section])))->toHaveKey('values');
    }

    $reads = collect($list['areas'])->flatten(1)->where('tool', 'read-admin')
        ->filter(fn (array $action): bool => collect($action['parameters'] ?? [])->every(fn (string $name): bool => str_ends_with($name, '?')));

    expect($reads->count())->toBeGreaterThan(15);

    foreach ($reads as $action) {
        toolData(callTool($owner, 'read-admin', ['action' => $action['action']]));
    }
});

test('the fields of every action can be described', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $actions = collect(toolData(callTool($owner, 'list-admin-actions'))['areas'])->flatten(1)->reject(fn (array $action): bool => isset($action['parameters']));

    foreach ($actions as $action) {
        toolData(callTool($owner, 'describe-admin-action', ['action' => $action['action']]));
    }

    expect(toolData(callTool($owner, 'describe-admin-action', ['action' => 'admin.settings.update', 'parameters' => ['module' => 'platform', 'section' => 'business']])))
        ->toHaveKey('fields.legal_name');

    expect(toolData(callTool($owner, 'describe-admin-action', ['action' => 'platform.teams.store']))['fields'])
        ->toHaveKeys(['name', 'type', 'parent_id']);
});

test('refused values come back by field and save nothing', function () {
    $owner = userWithRole(DefaultRole::Owner);

    $error = toolError(callTool($owner, 'change-admin', ['action' => 'platform.teams.store', 'fields' => ['name' => ' ', 'type' => 'branch', 'parent_id' => null]]));

    expect($error)->toContain('nothing was saved')->toContain('"name"')
        ->and(Team::query()->count())->toBe(0);
});

test('a user can only do what their own role allows', function () {
    $user = userWithPermissions([USE_ASSISTANT, 'platform.team.view']);

    $actions = collect(toolData(callTool($user, 'list-admin-actions'))['areas'])->flatten(1)->pluck('action');

    expect($actions)->toContain('platform.teams.index')->not->toContain('platform.teams.store')
        ->and(toolError(callTool($user, 'change-admin', ['action' => 'platform.teams.store', 'fields' => ['name' => 'North', 'type' => 'branch', 'parent_id' => null]])))->toContain('Not allowed')
        ->and(toolError(callTool($user, 'read-admin', ['action' => 'admin.settings.edit', 'parameters' => ['module' => 'platform', 'section' => 'business']])))->toContain('Not allowed')
        ->and(toolError(callTool($user, 'describe-admin-action', ['action' => 'platform.teams.store'])))->toContain('Not allowed')
        ->and(Team::query()->count())->toBe(0);
});

test('an admin cannot raise their own access', function () {
    $admin = adminUser();
    grantPermissions($admin->roles->first(), [USE_ASSISTANT]);
    $before = accessState();

    $error = toolError(callTool($admin, 'run-sensitive-admin-action', [
        'action' => 'platform.users.roles.update', 'parameters' => ['user' => $admin->id],
        'fields' => ['roles' => [DefaultRole::Owner->value]], 'confirmed' => true,
    ]));

    expect($error)->toContain('Not allowed')
        ->and(accessState())->toBe($before);
});

test('a sensitive action needs its own tool and a confirmation', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $user = User::factory()->create();
    $action = ['action' => 'platform.users.deactivate', 'parameters' => ['user' => $user->id]];

    expect(toolError(callTool($owner, 'change-admin', $action)))->toContain('run-sensitive-admin-action')
        ->and(toolError(callTool($owner, 'read-admin', $action)))->toContain('run-sensitive-admin-action')
        ->and(toolError(callTool($owner, 'run-sensitive-admin-action', [...$action, 'confirmed' => false])))->toContain('Nothing was done')
        ->and($user->refresh()->deactivated_at)->toBeNull();

    toolData(callTool($owner, 'run-sensitive-admin-action', [...$action, 'confirmed' => true]));

    expect($user->refresh()->deactivated_at)->not->toBeNull();
});

test('saving the bank details is sensitive', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $change = ['action' => 'admin.settings.update', 'parameters' => ['module' => 'platform', 'section' => 'payment-terms'], 'fields' => ['due_days' => 21]];
    $before = app(Settings::class)->get(PaymentTermsSettings::class)->toArray();

    expect(toolError(callTool($owner, 'change-admin', $change)))->toContain('run-sensitive-admin-action')
        ->and(app(Settings::class)->get(PaymentTermsSettings::class)->toArray())->toBe($before);

    toolData(callTool($owner, 'run-sensitive-admin-action', [...$change, 'confirmed' => true]));

    expect(app(Settings::class)->get(PaymentTermsSettings::class)->due_days)->toBe(21);
});

test('parameters cannot lead to another action', function () {
    $owner = userWithRole(DefaultRole::Owner);

    expect(toolError(callTool($owner, 'change-admin', ['action' => 'pipelines.admin.update', 'parameters' => ['pipeline' => 'order'], 'fields' => ['name' => 'X']])))->toContain('do not fit')
        ->and(toolError(callTool($owner, 'change-admin', ['action' => 'pipelines.admin.update'])))->toContain('pipeline')
        ->and(toolError(callTool($owner, 'change-admin', ['action' => 'platform.teams.update', 'parameters' => ['team' => 999], 'fields' => ['name' => 'X', 'type' => 'team']])))->toContain('no such record')
        ->and(toolError(callTool($owner, 'read-admin', ['action' => 'contacts.index'])))->toContain('no such action');
});

test('a custom field is described by type and added', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $entity = toolData(callTool($owner, 'read-admin', ['action' => 'platform.custom_fields.index']))['activeType'];
    $add = ['action' => 'platform.custom_fields.store', 'parameters' => ['entity' => $entity]];

    expect(toolData(callTool($owner, 'describe-admin-action', [...$add, 'fields' => ['type' => 'select']]))['fields'])->toHaveKey('options');

    toolData(callTool($owner, 'change-admin', [...$add, 'fields' => ['label' => 'Tyre size', 'type' => 'text', 'is_required' => false, 'show_on_documents' => false]]));

    expect(CustomField::query()->where('entity', $entity)->where('key', 'tyre_size')->exists())->toBeTrue();
});

test('a logo is uploaded', function () {
    Storage::fake('public');
    config(['filesystems.brand_disk' => 'public']);
    $owner = userWithRole(DefaultRole::Owner);
    $upload = ['action' => 'platform.brand_images.store', 'parameters' => ['image' => 'logo'], 'file_name' => 'logo.png'];

    expect(toolError(callTool($owner, 'upload-to-admin', [...$upload, 'content' => base64_encode('<?php echo 1;')])))->toContain('nothing was saved');

    toolData(callTool($owner, 'upload-to-admin', [...$upload, 'content' => base64_encode(UploadedFile::fake()->image('logo.png', 300, 100)->getContent())]));

    expect(app(Settings::class)->get(BrandSettings::class)->toArray())->not->toBe(BrandSettings::fromArray([])->toArray());
});

test('a role that requires two-factor login keeps claude out until it is set up', function () {
    $owner = userWithRole(DefaultRole::Owner);
    $owner->roles->first()->forceFill(['requires_two_factor' => true])->save();

    expect(toolError(callTool($owner->fresh(), 'read-admin', ['action' => 'platform.teams.index'])))->toContain('two-factor');
});

test('claude has no access without the permission, the module or an active account', function (Closure $user, int $status) {
    Passport::actingAs($user());

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus($status);
})->with([
    'no permission' => [fn (): User => userWithPermissions(['platform.team.view']), 403],
    'deactivated' => [fn (): User => tap(userWithRole(DefaultRole::Owner), fn (User $user) => $user->forceFill(['deactivated_at' => now()])->save()), 403],
    'module off' => [function (): User {
        app(SetModuleEnabled::class)->handle(null, 'assistant', false);

        return userWithRole(DefaultRole::Owner);
    }, 404],
]);

test('nothing of a call is left in the session', function () {
    $owner = userWithRole(DefaultRole::Owner);
    config(['session.driver' => 'database']);

    callTool($owner, 'change-admin', ['action' => 'platform.teams.store', 'fields' => ['name' => 'North', 'type' => 'branch', 'parent_id' => null]]);

    expect(DB::table('sessions')->count())->toBe(0)
        ->and(session()->all())->toBe([])
        ->and(Team::query()->sole()->name)->toBe('North');
});
