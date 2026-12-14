<?php

use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\PermissionDefinition;
use App\Modules\Platform\Enums\VisibilityScope;

function permissionDefinition(string $name, bool $scoped = false, array $defaultRoles = [], array $defaultScopes = []): PermissionDefinition
{
    return new PermissionDefinition(
        name: $name,
        label: 'Label',
        description: 'Description.',
        group: 'Group',
        scoped: $scoped,
        defaultRoles: $defaultRoles,
        defaultScopes: $defaultScopes,
    );
}

it('accepts names of the form <module-key>.<resource>.<ability>', function (string $name) {
    $registry = new PermissionRegistry;

    $registry->register(permissionDefinition($name));

    expect($registry->has($name))->toBeTrue();
})->with([
    'plain' => 'leads.lead.create',
    'snake_case parts' => 'pipelines.lost_reason.mark_won',
    'digits after the first letter' => 'billing.invoice2.void',
    'extension module key' => 'ext-acme-motors.fleet_car.assign',
]);

it('rejects declared names that do not follow the naming rule', function (string $name) {
    expect(fn () => (new PermissionRegistry)->register(permissionDefinition($name)))
        ->toThrow(InvalidArgumentException::class, 'must be named');
})->with([
    'two parts' => 'leads.create',
    'upper case' => 'Leads.lead.create',
    'camelCase ability' => 'pipelines.deal.markWon',
    'hyphen in a resource' => 'pipelines.lost-reason.update',
    'hyphen in a core module key' => 'lead-intake.lead.create',
    'double underscore' => 'leads.lead__x.create',
    'trailing underscore' => 'leads.lead_.create',
    'leading digit' => 'leads.1lead.create',
    'empty part' => 'leads..create',
    'spaces' => 'leads.lead .create',
    'scope suffix in a declaration' => 'leads.lead.view.own',
    'scope word as the ability' => 'leads.lead.team',
    'bare extension prefix' => 'ext-.thing.view',
]);

it('validates stored names with an optional own, team or all scope', function (string $name, bool $valid) {
    expect(PermissionRegistry::isValidName($name))->toBe($valid);
})->with([
    'unscoped' => ['leads.lead.create', true],
    'own scope' => ['leads.lead.view.own', true],
    'all scope' => ['leads.lead.view.all', true],
    'unknown scope' => ['leads.lead.view.mine', false],
    'five parts' => ['leads.lead.view.own.extra', false],
]);

it('expands a scoped declaration into one permission per scope', function () {
    $registry = new PermissionRegistry;

    $registry->register(permissionDefinition('pipelines.deal.view', scoped: true));

    expect($registry->names())->toBe(['pipelines.deal.view.own', 'pipelines.deal.view.team', 'pipelines.deal.view.all'])
        ->and($registry->has('pipelines.deal.view'))->toBeFalse()
        ->and($registry->definitionOf('pipelines.deal.view.team')?->name)->toBe('pipelines.deal.view')
        ->and($registry->moduleOf('pipelines.deal.view.team'))->toBe('pipelines')
        ->and($registry->moduleOf('pipelines.deal.archive'))->toBeNull();
});

it('rejects a second declaration of the same name', function () {
    $registry = new PermissionRegistry;
    $registry->register(permissionDefinition('leads.lead.create'));

    expect(fn () => $registry->register(permissionDefinition('leads.lead.create')))
        ->toThrow(InvalidArgumentException::class, 'already registered');
});

it('rejects defaults that do not match whether the permission is scoped', function (PermissionDefinition $definition, string $message) {
    expect(fn () => (new PermissionRegistry)->register($definition))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'roles without scopes on a scoped permission' => fn () => [permissionDefinition('leads.lead.view', scoped: true, defaultRoles: ['agent']), 'with a scope each'],
    'scopes on an unscoped permission' => fn () => [permissionDefinition('leads.lead.create', defaultScopes: ['agent' => VisibilityScope::Own]), 'cannot have default scopes'],
    'a malformed role key' => fn () => [permissionDefinition('leads.lead.create', defaultRoles: ['Sales Agent']), 'invalid default role key'],
]);

it('rejects a declaration without a label or group', function () {
    $definition = new PermissionDefinition('leads.lead.create', label: ' ', description: '', group: 'Leads');

    expect(fn () => (new PermissionRegistry)->register($definition))
        ->toThrow(InvalidArgumentException::class, 'needs a label and a group');
});

it('maps default roles to the permission names they are granted', function () {
    $scoped = permissionDefinition('pipelines.deal.view', scoped: true, defaultScopes: ['manager' => VisibilityScope::Team, 'agent' => VisibilityScope::Own]);
    $unscoped = permissionDefinition('pipelines.deal.create', defaultRoles: ['manager', 'agent']);

    expect($scoped->defaultGrants())->toBe(['manager' => 'pipelines.deal.view.team', 'agent' => 'pipelines.deal.view.own'])
        ->and($unscoped->defaultGrants())->toBe(['manager' => 'pipelines.deal.create', 'agent' => 'pipelines.deal.create']);
});

it('lists the access-management permissions', function () {
    $registry = new PermissionRegistry;

    $registry->register(
        permissionDefinition('platform.user.view'),
        new PermissionDefinition('platform.user.update', 'Manage users', 'Description.', 'Users', defaultRoles: ['admin'], managesAccess: true),
        new PermissionDefinition('platform.team.update', 'Manage teams', 'Description.', 'Teams', managesAccess: true),
    );

    expect($registry->accessManagementNames())->toBe(['platform.user.update', 'platform.team.update']);
});

it('rejects an access-management permission that is scoped or defaults to a role other than admin', function (PermissionDefinition $definition, string $message) {
    $registry = new PermissionRegistry;

    expect(fn () => $registry->register($definition))->toThrow(InvalidArgumentException::class, $message);

    expect($registry->all())->toBe([]);
})->with([
    'scoped' => [
        fn () => new PermissionDefinition('platform.user.update', 'Manage users', 'Description.', 'Users', scoped: true, managesAccess: true),
        'must not be scoped',
    ],
    'a manager default' => [
        fn () => new PermissionDefinition('platform.user.update', 'Manage users', 'Description.', 'Users', defaultRoles: ['admin', 'manager'], managesAccess: true),
        'may name only the admin role',
    ],
]);
