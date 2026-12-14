<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Database\Factories\PermissionFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * A stored permission name (ADR-0009 section 1, DES-0003 "Permission registry").
 *
 * Permissions are declared in code through `Contracts\PermissionRegistry` and
 * created here only by `Actions\SyncPermissions`; labels and descriptions stay
 * in the registry. Morph alias `platform.permission` (DES-0003 A9).
 *
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'guard_name'])]
#[UseFactory(PermissionFactory::class)]
class Permission extends SpatiePermission
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory;
}
