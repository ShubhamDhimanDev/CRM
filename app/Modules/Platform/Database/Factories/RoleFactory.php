<?php

namespace App\Modules\Platform\Database\Factories;

use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Roles for tests and local seeding. Real roles are created by
 * `Actions\SyncPermissions` (templates) and `Actions\CreateRole`.
 *
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * @var class-string<Role>
     */
    protected $model = Role::class;

    /**
     * Define the model's default state: a non-system role on the web guard.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'role_'.fake()->unique()->numberBetween(1, 99999),
            'guard_name' => 'web',
            'label' => mb_substr(fake()->jobTitle(), 0, 100),
            'description' => fake()->sentence(),
            'is_system' => false,
            'requires_two_factor' => false,
        ];
    }

    /**
     * A role whose users must sign in with a second factor.
     */
    public function requiresTwoFactor(): static
    {
        return $this->state(fn (array $attributes): array => [
            'requires_two_factor' => true,
        ]);
    }

    /**
     * A system role, which cannot be deleted or renamed by key.
     */
    public function system(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_system' => true,
        ]);
    }

    /**
     * One of the six default role templates, with its key, label and system
     * flag. Two-factor login is not required, so tests can open pages; add
     * `requiresTwoFactor()` for that.
     */
    public function template(DefaultRole $template): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => $template->value,
            'label' => $template->label(),
            'description' => $template->description(),
            'is_system' => $template->isSystem(),
        ]);
    }
}
