<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Database\Factories\PackRecordFactory;
use App\Modules\Platform\Enums\PackRecordOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One pack item that was seeded (DES-0006 P5): once a row exists the item is
 * never applied again, so admin edits and deletions survive every upgrade.
 * `record_type` is the morph alias of the seeded record; settings and module
 * switches have none. Written only by `Actions\ApplyPack`.
 *
 * @property int $id
 * @property string $pack_key
 * @property string $section
 * @property string $record_key
 * @property string|null $record_type
 * @property int|null $record_id
 * @property PackRecordOutcome $outcome
 * @property string $pack_version
 * @property CarbonImmutable $seeded_at
 */
#[Fillable(['pack_key', 'section', 'record_key', 'record_type', 'record_id', 'outcome', 'pack_version', 'seeded_at'])]
#[UseFactory(PackRecordFactory::class)]
class PackRecord extends Model
{
    /** @use HasFactory<PackRecordFactory> */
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
            'record_id' => 'integer',
            'outcome' => PackRecordOutcome::class,
            'seeded_at' => 'immutable_datetime',
        ];
    }
}
