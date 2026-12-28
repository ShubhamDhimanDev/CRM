<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use App\Modules\Scheduling\Models\Vehicle;

/**
 * The technicians for their admin page, with the times they are away from
 * today on.
 */
class TechnicianList
{
    private const int BLOCKS_LISTED = 50;

    public function __construct(
        private readonly Settings $settings,
        private readonly BookingTimes $times,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function handle(): array
    {
        $clock = Clock::fromSettings($this->settings);
        $technicians = Technician::query()->with(['user:id,name,email,deactivated_at', 'vehicle:id,name'])->orderBy('position')->orderBy('id')->get();
        $blocks = TechnicianBlock::query()
            ->whereIn('user_id', $technicians->pluck('user_id'))
            ->where('ends_at', '>', $clock->startOfLocalDay($clock->now()))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->groupBy('user_id');

        return array_values($technicians->map(fn (Technician $technician): array => [
            'id' => $technician->id,
            'name' => $technician->user->name,
            'email' => $technician->user->email,
            'colour' => $technician->colour,
            'vehicle' => $technician->vehicle === null ? null : ['id' => $technician->vehicle->id, 'name' => $technician->vehicle->name],
            'isActive' => $technician->is_active,
            'isUserActive' => $technician->user->deactivated_at === null,
            'blocks' => array_values(($blocks->get($technician->user_id) ?? collect())
                ->take(self::BLOCKS_LISTED)
                ->map(fn (TechnicianBlock $block): array => $this->block($clock, $block))
                ->all()),
        ])->all());
    }

    /**
     * The active users who are no technicians yet.
     *
     * @return list<array{value: string, label: string}>
     */
    public function candidates(): array
    {
        return array_values(User::query()
            ->whereNull('deactivated_at')
            ->whereNotIn('id', Technician::query()->select('user_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['value' => (string) $user->id, 'label' => $user->name])
            ->all());
    }

    /**
     * The vehicles in use.
     *
     * @return list<array{value: string, label: string}>
     */
    public function vehicles(): array
    {
        return array_values(Vehicle::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Vehicle $vehicle): array => ['value' => (string) $vehicle->id, 'label' => $vehicle->name])
            ->all());
    }

    /**
     * @return array{id: int, label: string, reason: string|null, isAllDay: bool, startsOn: string, startsTime: string, endsOn: string, endsTime: string}
     */
    private function block(Clock $clock, TechnicianBlock $block): array
    {
        $start = $clock->toLocal($block->starts_at);
        $end = $clock->toLocal($block->ends_at);
        $isAllDay = $start->format('H:i') === '00:00' && $end->format('H:i') === '00:00';
        // An all-day block ends at the start of the day after its last one.
        $lastDay = $isAllDay ? $end->subDay()->toDateString() : $end->toDateString();
        $first = $this->times->day($start->toDateString());
        $last = $this->times->day($lastDay);

        return [
            'id' => $block->id,
            'label' => match (true) {
                $isAllDay => $first === $last ? $first : "{$first} - {$last}",
                $first === $last => "{$first}, ".$this->times->window($block->starts_at, $block->ends_at),
                default => "{$first}, ".$this->times->time($block->starts_at)." - {$last}, ".$this->times->time($block->ends_at),
            },
            'reason' => $block->reason,
            'isAllDay' => $isAllDay,
            'startsOn' => $start->toDateString(),
            'startsTime' => $isAllDay ? '09:00' : $start->format('H:i'),
            'endsOn' => $lastDay,
            'endsTime' => $isAllDay ? '17:00' : $end->format('H:i'),
        ];
    }
}
