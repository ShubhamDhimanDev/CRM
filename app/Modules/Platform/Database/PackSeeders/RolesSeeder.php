<?php

namespace App\Modules\Platform\Database\PackSeeders;

use App\Modules\Platform\Actions\CreateRole;
use App\Modules\Platform\Actions\UpdateRole;
use App\Modules\Platform\Contracts\PackSectionSeeder;
use App\Modules\Platform\Data\PackContext;
use App\Modules\Platform\Data\RoleData;
use App\Modules\Platform\Data\SeededRecord;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\PlatformModule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The `roles` pack section (DES-0006): role labels for the default role
 * templates and extra roles, record key = role key.
 *
 * A role template that still has its starting label and description is
 * relabelled through `UpdateRole`; a template an admin already renamed, or
 * any other existing role, is adopted as it is. A missing role is created
 * through `CreateRole`, without permissions.
 *
 * Role labels are unique, so an item whose label another role already uses
 * is left pending and reported, never forced under another label; a later
 * `crm:upgrade` seeds it once the label is free (REV-0015 finding 3).
 */
class RolesSeeder implements PackSectionSeeder
{
    public function __construct(
        private readonly CreateRole $createRole,
        private readonly UpdateRole $updateRole,
    ) {}

    public static function section(): string
    {
        return 'roles';
    }

    public static function module(): string
    {
        return PlatformModule::key();
    }

    public function rules(): array
    {
        return [
            'key' => ['regex:/^[a-z][a-z0-9_]*$/', 'max:125'],
            'label' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function recordKey(array $item): string
    {
        return (string) $item['key'];
    }

    public function pendingReason(array $item): ?string
    {
        if ($this->find($item) !== null) {
            return null;
        }

        $conflict = $this->labelConflict($item);

        return $conflict === null ? null : "{$conflict}; rename that role and run `php artisan crm:upgrade` again";
    }

    public function find(array $item): ?SeededRecord
    {
        $role = $this->role($this->recordKey($item));

        return $role === null || $this->isUntouchedTemplate($role) ? null : SeededRecord::of($role);
    }

    public function create(array $item, PackContext $context): SeededRecord
    {
        $key = $this->recordKey($item);
        $role = $this->role($key);
        $label = (string) $item['label'];
        $description = is_string($item['description'] ?? null) ? $item['description'] : null;

        try {
            $saved = $role === null
                ? $this->createRole->handle(null, new RoleData($key, $label, $description))
                : $this->updateRole->handle(null, $role, new RoleData($key, $label, $description ?? $role->description));
        } catch (ValidationException $exception) {
            $reason = $this->labelConflict($item) ?? $exception->getMessage();

            throw new RuntimeException("The role [{$key}] cannot be seeded: {$reason}", previous: $exception);
        }

        return SeededRecord::of($saved);
    }

    /**
     * Names the other role that uses the item's label, compared like
     * `RoleValidationRules` does, or null when the label is free.
     *
     * @param  array<string, mixed>  $item
     */
    private function labelConflict(array $item): ?string
    {
        $label = (string) $item['label'];

        $other = Role::query()
            ->where('guard_name', config('auth.defaults.guard'))
            ->whereNot('name', $this->recordKey($item))
            ->whereRaw('lower(label) = lower(?)', [$label])
            ->first();

        return $other === null ? null : "the label [{$label}] is already used by the role [{$other->name}]";
    }

    private function role(string $key): ?Role
    {
        return Role::query()->where('guard_name', config('auth.defaults.guard'))->where('name', $key)->first();
    }

    /**
     * A default role template nobody has relabelled since it was created.
     */
    private function isUntouchedTemplate(Role $role): bool
    {
        $template = DefaultRole::tryFrom($role->name);

        return $template !== null && $role->label === $template->label() && $role->description === $template->description();
    }
}
