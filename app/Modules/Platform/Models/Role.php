<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Database\Factories\RoleFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A role (ADR-0009 section 2, DES-0003 "Roles"): spatie's role plus a display
 * label, a description and the system flag.
 *
 * `name` is the stable role key (`owner`, `agent`, ...). Roles are created,
 * changed, deleted and granted only through Platform Actions, which enforce
 * the role rules and write the audit log. Morph alias `platform.role`
 * (DES-0003 A9).
 *
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property string $label
 * @property string|null $description
 * @property bool $is_system
 * @property bool $requires_two_factor
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'guard_name', 'label', 'description', 'is_system', 'requires_two_factor'])]
#[UseFactory(RoleFactory::class)]
class Role extends SpatieRole
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'requires_two_factor' => 'boolean',
        ];
    }
}
