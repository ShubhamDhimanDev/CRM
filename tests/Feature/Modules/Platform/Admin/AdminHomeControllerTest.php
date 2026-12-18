<?php

use App\Models\User;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Role;

it('sends the user to the first admin page they may open', function (Closure $user, string $first) {
    $this->actingAs($user())->get(route('admin.index'))->assertRedirect($first);
})->with([
    'owner' => [fn (): User => userWithRole(DefaultRole::Owner), '/admin/platform/settings/brand'],
    'admin' => [fn (): User => adminUser(), '/admin/platform/settings/brand'],
    'accounts' => [fn (): User => userWithRole(grantPermissions(Role::factory()->template(DefaultRole::Accounts)->create(), ['platform.commerce_settings.update'])), '/admin/platform/settings/tax'],
    'module switcher only' => [fn (): User => userWithPermissions(['platform.module.update']), '/admin/platform/modules'],
]);

it('refuses users without any admin page with 403', function (DefaultRole $role) {
    $this->actingAs(userWithRole($role))->get(route('admin.index'))->assertForbidden();
})->with([DefaultRole::Manager, DefaultRole::Agent, DefaultRole::FieldTechnician]);

it('sends guests to the sign-in page', function () {
    $this->get(route('admin.index'))->assertRedirect(route('login'));
});

it('tells the shared navigation whether the user has an admin page', function (Closure $user, bool $hasAdmin) {
    $this->actingAs($user())->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('navigation.hasAdmin', $hasAdmin));
})->with([
    'settings editor' => [fn (): User => userWithPermissions(['platform.settings.update']), true],
    'agent' => [fn (): User => userWithRole(DefaultRole::Agent), false],
]);
