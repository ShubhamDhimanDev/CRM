<?php

namespace App\Modules\Scheduling\Models;

use App\Modules\Scheduling\Data\MapPlace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What the map service said about an address, by the hash of the address
 * (DES-0041). Without a position the service does not know the address.
 *
 * Google allows keeping a position for 30 days, so rows are not used after 29
 * and deleted by then (`model:prune`, scheduled by the Scheduling provider).
 *
 * @property int $id
 * @property string $address_hash
 * @property float|null $latitude
 * @property float|null $longitude
 * @property bool $is_exact
 * @property CarbonImmutable $located_at
 */
#[Fillable(['address_hash', 'latitude', 'longitude', 'is_exact', 'located_at'])]
class AddressLocation extends Model
{
    use MassPrunable;

    public const int KEPT_DAYS = 29;

    public $timestamps = false;

    /**
     * @param  string|null  $country  Where the address was looked up first
     */
    public static function hashOf(string $address, ?string $country): string
    {
        return hash('sha256', $country.'|'.Str::lower(Str::squish($address)));
    }

    /**
     * @return Builder<self>
     */
    public static function usable(): Builder
    {
        return self::query()->where('located_at', '>', self::oldest());
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('located_at', '<=', self::oldest());
    }

    public function place(): ?MapPlace
    {
        return $this->latitude === null || $this->longitude === null ? null : new MapPlace($this->latitude, $this->longitude, $this->is_exact);
    }

    private static function oldest(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays(self::KEPT_DAYS);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_exact' => 'boolean',
            'located_at' => 'immutable_datetime',
        ];
    }
}
