<?php

use App\Models\User;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Data\JsonContent;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Team;
use App\Modules\Platform\Notifications\InvitationNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Assert;
use Tests\Feature\Modules\Platform\Fixtures\Directory\DirectoryModule;
use Tests\Feature\Modules\Platform\Fixtures\Insights\InsightsModule;
use Tests\Feature\Modules\Platform\Fixtures\Invoicing\InvoicingModule;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\LedgerModule;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/**
 * MySQL stores the keys of a JSON object in an order of its own, so there
 * `toBe()` takes arrays that differ in key order only. The other databases
 * keep the order, and there it still counts.
 */
expect()->pipe('toBe', function (Closure $next, mixed $expected): void {
    if (is_array($this->value) && is_array($expected) && getenv('DB_CONNECTION') === 'mysql' && JsonContent::same($this->value, $expected)) {
        Assert::assertTrue(true);

        return;
    }

    $next();
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * SQL written with double-quoted names, as SQLite has them, with the quotes
 * of the database the tests run on, to compare with a query that was sent.
 */
function sqlInDialect(string $sql): string
{
    return DB::getDriverName() === 'sqlite' ? $sql : str_replace('"', '`', $sql);
}

/**
 * A new user holding the given role; a default role template is created when
 * it does not exist yet.
 */
function userWithRole(DefaultRole|Role $role): User
{
    if ($role instanceof DefaultRole) {
        $role = Role::query()->where('name', $role->value)->first()
            ?? Role::factory()->template($role)->create();
    }

    return User::factory()->create()->assignRole($role);
}

/**
 * A new user holding the Admin role with the Admin role's default grants
 * (Platform's permissions), stored without a sync run, so no audit row.
 */
function adminUser(): User
{
    $admin = Role::query()->where('name', DefaultRole::Admin->value)->first()
        ?? Role::factory()->template(DefaultRole::Admin)->create();

    $defaults = [];

    foreach (app(PermissionRegistry::class)->all() as $definition) {
        $defaults = [...$defaults, ...array_values(array_intersect_key($definition->defaultGrants(), [DefaultRole::Admin->value => true]))];
    }

    return userWithRole(grantPermissions($admin, $defaults));
}

/**
 * Grants a role the given stored permission names, creating missing ones.
 *
 * @param  list<string>  $permissions
 */
function grantPermissions(Role $role, array $permissions): Role
{
    foreach ($permissions as $name) {
        Permission::findOrCreate($name);
    }

    return $role->givePermissionTo($permissions);
}

/**
 * A new custom role granting the given stored permission names.
 *
 * @param  list<string>  $permissions
 * @param  array<string, mixed>  $attributes
 */
function roleWithPermissions(array $permissions, array $attributes = []): Role
{
    return grantPermissions(Role::factory()->create($attributes), $permissions);
}

/**
 * The key of a new role without permissions, for an invitation that needs one.
 */
function anyRoleName(): string
{
    return Role::factory()->create()->name;
}

/**
 * A new user holding a new custom role that grants the given stored permission names.
 *
 * @param  list<string>  $permissions
 */
function userWithPermissions(array $permissions): User
{
    return userWithRole(roleWithPermissions($permissions));
}

/**
 * Declares the permissions the delegation-limit tests hand out: "Export
 * reports" and "Void invoices" (unscoped) and "View deals" (scoped).
 */
function registerAccessTestPermissions(): void
{
    app(PermissionRegistry::class)->register(
        new PermissionDefinition('testing.report.export', 'Export reports', 'Export reports.', 'Reports'),
        new PermissionDefinition('testing.invoice.void', 'Void invoices', 'Void invoices.', 'Invoices'),
        new PermissionDefinition('testing.deal.view', 'View deals', 'See deals.', 'Deals', scoped: true),
    );
}

/**
 * Every role, grant, role assignment, team, team membership and primary
 * team and the number of audit rows, to prove a refused access change wrote
 * nothing.
 *
 * @return array{roles: list<array<string, mixed>>, grants: list<array<string, mixed>>, assignments: list<array<string, mixed>>, teams: list<array<string, mixed>>, memberships: list<array<string, mixed>>, primary_teams: array<int, int|null>, audit_rows: int}
 */
function accessState(): array
{
    $rows = fn (string $table, array $order): array => DB::table($table)
        ->orderBy($order[0])
        ->orderBy($order[1])
        ->get()
        ->map(fn (object $row): array => (array) $row)
        ->values()
        ->all();

    return [
        'roles' => $rows('roles', ['id', 'id']),
        'grants' => $rows('role_has_permissions', ['role_id', 'permission_id']),
        'assignments' => $rows('model_has_roles', ['role_id', 'model_id']),
        'teams' => $rows('teams', ['id', 'id']),
        'memberships' => $rows('team_user', ['team_id', 'user_id']),
        'primary_teams' => User::query()->orderBy('id')->pluck('primary_team_id', 'id')->all(),
        'audit_rows' => AuditLog::query()->count(),
    ];
}

/**
 * `accessState()` plus every invitation and user row, to prove a refused
 * invitation or user change wrote nothing (TASK-0020).
 *
 * @return array{access: array<string, mixed>, invitations: list<array<string, mixed>>, users: list<array<string, mixed>>}
 */
function userAdminState(): array
{
    $rows = fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->values()->all();

    return [
        'access' => accessState(),
        'invitations' => $rows('invitations'),
        'users' => $rows('users'),
    ];
}

/**
 * The plain token of the last invitation email sent to the address
 * (TASK-0020). The Notification facade must be faked.
 */
function invitationTokenSentTo(string $email): string
{
    $sent = Notification::sent(
        new AnonymousNotifiable,
        InvitationNotification::class,
        fn (InvitationNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => ($notifiable->routes['mail'] ?? null) === $email,
    );

    expect($sent)->not->toBeEmpty();

    return $sent->last()->token;
}

/**
 * Registers the fixture modules: Ledger (optional, on), Invoicing (optional,
 * on, hard on Ledger), Insights (optional, off, guarded on Ledger, events of
 * Invoicing) and Directory (core).
 */
function registerFixtureModules(): ModuleRegistry
{
    $modules = app(ModuleRegistry::class);
    $modules->register(LedgerModule::class, InvoicingModule::class, InsightsModule::class, DirectoryModule::class);

    return $modules;
}

/**
 * Asserts that a user whose only grant for the scoped ability is `own` sees
 * their own records and not those of a colleague in the same team, both in
 * `visibleTo` queries and in `RecordVisibility::allows()` (ADR-0009
 * section 4, DES-0003 "Authorization & tenancy"). Every module's list,
 * search and export test calls it for its scoped models.
 *
 * @param  string  $permission  The scoped ability without a scope, for example `pipelines.deal.view`; it must be registered
 * @param  Closure(User, Team): (Model&HasVisibility)  $makeRecord  Creates a record owned by the user in the team
 */
function assertOwnScopeHidesOtherUsersRecords(string $permission, Closure $makeRecord): void
{
    $viewer = userWithPermissions(["{$permission}.own"]);
    $colleague = User::factory()->create();
    $team = Team::factory()->withMembers([$viewer, $colleague])->create();

    $own = $makeRecord($viewer, $team);
    $others = $makeRecord($colleague, $team);

    assertVisibleRecords($viewer, $permission, [$own, $others], visible: [$own], hidden: [$others]);
}

/**
 * Asserts that a user whose only grant for the scoped ability is `team`
 * sees the records of their team and its sub-teams and not those of
 * another team, both in `visibleTo` queries and in
 * `RecordVisibility::allows()` (ADR-0009 section 4, DES-0003 "Authorization
 * & tenancy"). Every module's list, search and export test calls it for its
 * scoped models.
 *
 * @param  string  $permission  The scoped ability without a scope, for example `pipelines.deal.view`; it must be registered
 * @param  Closure(User, Team): (Model&HasVisibility)  $makeRecord  Creates a record owned by the user in the team
 */
function assertTeamScopeHidesOtherTeamsRecords(string $permission, Closure $makeRecord): void
{
    $viewer = userWithPermissions(["{$permission}.team"]);
    $teammate = User::factory()->create();
    $subTeamMember = User::factory()->create();
    $outsider = User::factory()->create();

    $team = Team::factory()->withMembers([$viewer, $teammate])->create();
    $subTeam = Team::factory()->childOf($team)->withMembers([$subTeamMember])->create();
    $otherTeam = Team::factory()->withMembers([$outsider])->create();

    $teamRecord = $makeRecord($teammate, $team);
    $subTeamRecord = $makeRecord($subTeamMember, $subTeam);
    $otherTeamRecord = $makeRecord($outsider, $otherTeam);

    assertVisibleRecords(
        $viewer,
        $permission,
        [$teamRecord, $subTeamRecord, $otherTeamRecord],
        visible: [$teamRecord, $subTeamRecord],
        hidden: [$otherTeamRecord],
    );
}

/**
 * Asserts which of the records the user reaches for the scoped ability,
 * through the `visibleTo` scope and through `RecordVisibility::allows()`.
 *
 * @param  list<Model&HasVisibility>  $records
 * @param  list<Model&HasVisibility>  $visible
 * @param  list<Model&HasVisibility>  $hidden
 */
function assertVisibleRecords(User $user, string $permission, array $records, array $visible, array $hidden): void
{
    $model = $records[0];
    $keys = fn (array $models): array => array_map(fn (Model $record): mixed => $record->getKey(), $models);
    $candidates = $keys($records);

    $found = $model->newQuery()
        ->whereKey($candidates)
        ->visibleTo($user, $permission)
        ->orderBy($model->getKeyName())
        ->pluck($model->getKeyName())
        ->all();

    $expected = $keys($visible);
    sort($expected);

    expect($found)->toEqual($expected);

    $visibility = app(RecordVisibility::class);

    foreach ($visible as $record) {
        expect($visibility->allows($user, $permission, $record))->toBeTrue();
    }

    foreach ($hidden as $record) {
        expect($visibility->allows($user, $permission, $record))->toBeFalse();
    }
}

/**
 * A key pair for the access tokens of a connected Claude, made once per run.
 */
function useSigningKeys(): void
{
    static $keys = null;

    if ($keys === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        $keys = ['passport.private_key' => $private, 'passport.public_key' => openssl_pkey_get_details($key)['key']];
    }

    config($keys);
}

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
