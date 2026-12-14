<?php

use App\Models\User;
use App\Modules\Platform\Models\Permission;
use App\Modules\Platform\Models\Role;
use Illuminate\Database\ClassMorphViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

test('the morph map is enforced', function () {
    expect(Relation::requiresMorphMap())->toBeTrue();
});

test('users, roles and permissions have their Platform morph aliases', function (string $class, string $alias) {
    expect((new $class)->getMorphClass())->toBe($alias)
        ->and(Relation::getMorphedModel($alias))->toBe($class);
})->with([
    'user' => [User::class, 'platform.user'],
    'role' => [Role::class, 'platform.role'],
    'permission' => [Permission::class, 'platform.permission'],
]);

it('refuses a polymorphic reference to a model without an alias', function () {
    $unaliased = new class extends Model {};

    expect(fn () => $unaliased->getMorphClass())->toThrow(ClassMorphViolationException::class);
});

it('stores the user alias on role assignments', function () {
    $user = User::factory()->create()->assignRole(Role::factory()->create());

    expect(DB::table('model_has_roles')->where('model_id', $user->id)->value('model_type'))->toBe('platform.user');
});

it('keeps the Platform aliases when a module registers its own', function () {
    $previous = Relation::morphMap();
    $model = new class extends Model {};

    Relation::morphMap(['testing.widget' => $model::class]);

    expect($model->getMorphClass())->toBe('testing.widget')
        ->and((new User)->getMorphClass())->toBe('platform.user');

    Relation::morphMap($previous, false);
});
