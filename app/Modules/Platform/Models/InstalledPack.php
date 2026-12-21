<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Database\Factories\InstalledPackFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The industry pack chosen at install and the version last applied
 * (DES-0006 "Version store"). The implicit `core` pack is not stored here.
 * Written only by `Actions\ApplyPack`.
 *
 * @property int $id
 * @property string $key
 * @property string $version
 * @property CarbonImmutable $applied_at
 * @property CarbonImmutable $last_applied_at
 */
#[Fillable(['key', 'version', 'applied_at', 'last_applied_at'])]
#[UseFactory(InstalledPackFactory::class)]
class InstalledPack extends Model
{
    /** @use HasFactory<InstalledPackFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applied_at' => 'immutable_datetime',
            'last_applied_at' => 'immutable_datetime',
        ];
    }
}
