<?php

namespace App\Modules\Scheduling\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Scheduling\Events\TechnicianOnTheWay;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\SchedulingModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "the technician is on the way" (DES-0029, #32). It does
 * not fire for a job that was moved or given away meanwhile, nor when the
 * queue stood still for so long that the news is old.
 */
class TechnicianOnTheWayTrigger implements Trigger
{
    private const int NEWS_MINUTES = 60;

    public function key(): string
    {
        return 'scheduling.technician_on_the_way';
    }

    public function label(): string
    {
        return __('The technician is on the way to a job');
    }

    public function module(): string
    {
        return SchedulingModule::key();
    }

    public function event(): string
    {
        return TechnicianOnTheWay::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof TechnicianOnTheWay
            ? Booking::query()->where('on_the_way_at', '>', now()->subMinutes(self::NEWS_MINUTES))->find($event->bookingId)
            : null;
    }

    public function anchors(): array
    {
        return [];
    }

    public function anchorLabel(string $anchor): string
    {
        return $anchor;
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        return null;
    }
}
