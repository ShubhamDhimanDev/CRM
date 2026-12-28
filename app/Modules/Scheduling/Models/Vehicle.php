<?php

namespace App\Modules\Scheduling\Models;

use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Scheduling\Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A vehicle jobs are done with (DES-0022 "Dispatch"). Morph alias
 * `scheduling.vehicle`. Taken out of use, never deleted.
 *
 * @property int $id
 * @property string $name
 * @property string|null $registration
 * @property bool $is_active
 */
#[Fillable(['name', 'registration', 'is_active'])]
#[UseFactory(VehicleFactory::class)]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'scheduling.vehicle';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
