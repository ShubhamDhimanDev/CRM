<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes a time a technician cannot be booked. Bookings in that time
 * stay, so the caller tells how many there are. The technician's row is
 * locked, as for a booking: a booking made at the same moment sees the block
 * or is counted. The caller authorises `scheduling.technician.update`.
 */
class SaveTechnicianBlock
{
    public const int REASON_MAX = 255;

    public function __construct(private readonly Clock $clock) {}

    /**
     * @param  TechnicianBlock|null  $block  Null for a new one
     *
     * @throws ValidationException keyed `ends`
     */
    public function handle(User $actor, Technician $technician, ?TechnicianBlock $block, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?string $reason): TechnicianBlock
    {
        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages(['ends' => __('The end must be after the start.')]);
        }

        if ($endsAt->greaterThan($this->clock->toLocal($startsAt)->addDays(TechnicianBlock::DAYS_MAX))) {
            throw ValidationException::withMessages(['ends' => __('One entry can cover at most :days days. Add another one for the rest.', ['days' => TechnicianBlock::DAYS_MAX])]);
        }

        return DB::transaction(function () use ($actor, $technician, $block, $startsAt, $endsAt, $reason): TechnicianBlock {
            $technician = Technician::query()->lockForUpdate()->findOrFail($technician->id);
            $block = $block === null
                ? new TechnicianBlock(['user_id' => $technician->user_id, 'created_by' => $actor->id])
                : TechnicianBlock::query()->where('user_id', $technician->user_id)->lockForUpdate()->findOrFail($block->id);
            $block->fill(['starts_at' => $startsAt->utc(), 'ends_at' => $endsAt->utc(), 'reason' => $reason])->save();

            return $block;
        });
    }
}
