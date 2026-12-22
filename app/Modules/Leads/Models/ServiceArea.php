<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\ServiceAreaFactory;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A service zone (DES-0007 "Leads", #6). Morph alias `leads.service_area`.
 * A lead whose postcode or locality matches none of the areas is flagged
 * out of area; with no areas configured nothing is flagged. Archived, never
 * deleted.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, ServiceAreaLocation> $locations
 */
#[Fillable(['key', 'name', 'archived_at'])]
#[UseFactory(ServiceAreaFactory::class)]
class ServiceArea extends Model
{
    /** @use HasFactory<ServiceAreaFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'leads.service_area';

    /**
     * @return HasMany<ServiceAreaLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(ServiceAreaLocation::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'archived_at' => 'immutable_datetime',
        ];
    }
}
