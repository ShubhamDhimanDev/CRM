<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A photo of a job (DES-0022). Morph alias `scheduling.booking_photo`. The
 * files are on the private disk; who sees the job sees them.
 *
 * @property int $id
 * @property int $booking_id
 * @property string $path
 * @property string $thumbnail_path
 * @property int $width
 * @property int $height
 * @property int|null $uploaded_by
 * @property CarbonImmutable|null $created_at
 * @property-read Booking $booking
 * @property-read User|null $uploader
 */
#[Fillable(['booking_id', 'path', 'thumbnail_path', 'width', 'height', 'uploaded_by'])]
class BookingPhoto extends Model
{
    use RecordsAudit;

    public const string ALIAS = 'scheduling.booking_photo';

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function auditLabel(): ?string
    {
        return $this->booking->deal->title;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['booking_id' => 'integer', 'width' => 'integer', 'height' => 'integer', 'uploaded_by' => 'integer'];
    }
}
