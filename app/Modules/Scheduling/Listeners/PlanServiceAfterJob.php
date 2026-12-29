<?php

namespace App\Modules\Scheduling\Listeners;

use App\Modules\Scheduling\Actions\PlanNextService;
use App\Modules\Scheduling\Events\JobCompleted;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Plans the next service of what a finished job was done on (DES-0028).
 */
class PlanServiceAfterJob implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(private readonly PlanNextService $planNextService) {}

    public function handle(JobCompleted $event): void
    {
        $booking = Booking::query()->find($event->bookingId);

        if ($booking !== null) {
            $this->planNextService->handle($booking);
        }
    }
}
