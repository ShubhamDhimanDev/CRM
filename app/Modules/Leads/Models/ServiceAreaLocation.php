<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\ServiceAreaLocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A postcode or locality a service area covers (DES-0007 "Leads"). Matched
 * exactly: postcodes are stored trimmed and upper-cased, localities trimmed
 * and lower-cased (ADR-0007), and `MatchServiceArea` normalises the lead's
 * values the same way.
 *
 * @property int $id
 * @property int $service_area_id
 * @property string|null $postcode
 * @property string|null $locality_normalized
 * @property-read ServiceArea $serviceArea
 */
#[Fillable(['service_area_id', 'postcode', 'locality_normalized'])]
#[UseFactory(ServiceAreaLocationFactory::class)]
class ServiceAreaLocation extends Model
{
    /** @use HasFactory<ServiceAreaLocationFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<ServiceArea, $this>
     */
    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_area_id' => 'integer',
        ];
    }
}
