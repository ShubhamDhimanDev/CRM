<?php

namespace App\Modules\Platform\Database\Factories;

use App\Modules\Platform\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Stored permission names for tests. Real permissions are created only by
 * `Actions\SyncPermissions` from the registry.
 *
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    /**
     * @var class-string<Permission>
     */
    protected $model = Permission::class;

    /**
     * Define the model's default state: a well-formed name on the web guard.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'testing.resource_'.fake()->unique()->numberBetween(1, 99999).'.view',
            'guard_name' => 'web',
        ];
    }
}
