<?php

use App\Models\User;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Contracts\SettingsGroup;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Models\Team;

/**
 * A user with a default role that has the permissions a new install gives it.
 */
function staffMember(DefaultRole $role, ?Team $team = null): User
{
    $stored = Role::query()->where('name', $role->value)->first() ?? Role::factory()->template($role)->create();
    $grants = [];

    foreach (app(PermissionRegistry::class)->all() as $definition) {
        $grants = [...$grants, ...array_values(array_intersect_key($definition->defaultGrants(), [$role->value => true]))];
    }

    $user = userWithRole(grantPermissions($stored, $grants));

    if ($team !== null) {
        $team->members()->attach($user->id, ['is_manager' => $role === DefaultRole::Manager]);
        $user->forceFill(['primary_team_id' => $team->id])->save();
    }

    return $user;
}

/**
 * The people the record access tests look through: a team with a manager and
 * two agents, an agent of another team, and the roles without a team.
 *
 * @return array{sales: Team, service: Team, admin: User, manager: User, agent: User, colleague: User, outsider: User, accounts: User, technician: User}
 */
function salesOffice(): array
{
    $sales = Team::factory()->create();
    $service = Team::factory()->create();

    return [
        'sales' => $sales,
        'service' => $service,
        'admin' => staffMember(DefaultRole::Admin),
        'manager' => staffMember(DefaultRole::Manager, $sales),
        'agent' => staffMember(DefaultRole::Agent, $sales),
        'colleague' => staffMember(DefaultRole::Agent, $sales),
        'outsider' => staffMember(DefaultRole::Agent, $service),
        'accounts' => staffMember(DefaultRole::Accounts),
        'technician' => staffMember(DefaultRole::FieldTechnician, $service),
    ];
}

/**
 * Stores a settings group; keys that are left out keep their default.
 *
 * @param  class-string<SettingsGroup>  $group
 * @param  array<string, mixed>  $values
 */
function storeSettings(string $group, array $values): void
{
    Setting::factory()->forGroup($group, $values)->create();
}

/**
 * The CSV rows an export sent, without its heading.
 *
 * @return list<list<string|null>>
 */
function exportedRows(string $csv): array
{
    $lines = preg_split('/\r?\n/', trim(ltrim($csv, "\u{FEFF}"))) ?: [];

    return array_map(fn (string $line): array => str_getcsv($line, escape: ''), array_slice($lines, 1));
}
