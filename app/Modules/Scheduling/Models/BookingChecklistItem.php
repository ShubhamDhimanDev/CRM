<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An item of the checklist of one job (DES-0022). While the job is still to
 * be done only ticked items have a row; completing it keeps the whole list.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $position
 * @property string $label
 * @property CarbonImmutable|null $done_at
 * @property int|null $done_by
 * @property-read User|null $doer
 */
#[Fillable(['booking_id', 'position', 'label', 'done_at', 'done_by'])]
class BookingChecklistItem extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['booking_id' => 'integer', 'position' => 'integer', 'done_at' => 'immutable_datetime', 'done_by' => 'integer'];
    }
}
