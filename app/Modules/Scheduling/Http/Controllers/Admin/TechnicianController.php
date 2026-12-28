<?php

namespace App\Modules\Scheduling\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Scheduling\Actions\AddTechnician;
use App\Modules\Scheduling\Actions\DeleteTechnicianBlock;
use App\Modules\Scheduling\Actions\ReorderTechnicians;
use App\Modules\Scheduling\Actions\SaveTechnicianBlock;
use App\Modules\Scheduling\Actions\UpdateTechnician;
use App\Modules\Scheduling\Http\Requests\TechnicianBlockRequest;
use App\Modules\Scheduling\Http\Requests\TechnicianRequest;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\TechnicianBlock;
use App\Modules\Scheduling\Queries\TechnicianList;
use App\Modules\Scheduling\Queries\TechnicianTimes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The technicians admin page: who can be booked, in which order the calendar
 * shows them, and when they are away (DES-0010 B1, TASK-0130). Routes require
 * `scheduling.technician.update`.
 */
class TechnicianController extends Controller
{
    public function index(TechnicianList $technicians): Response
    {
        return Inertia::render('scheduling/admin/technicians', [
            'technicians' => $technicians->handle(),
            'users' => $technicians->candidates(),
            'vehicles' => $technicians->vehicles(),
        ]);
    }

    public function store(TechnicianRequest $request, AddTechnician $addTechnician): RedirectResponse
    {
        $technician = $addTechnician->handle($request->integer('user_id'), $request->colour(), $request->vehicleId());

        return $this->saved(__(':name can be booked now.', ['name' => $technician->user->name]));
    }

    public function update(TechnicianRequest $request, Technician $technician, UpdateTechnician $updateTechnician): RedirectResponse
    {
        $technician = $updateTechnician->handle($technician, $request->colour(), $request->boolean('is_active'), $request->vehicleId($technician->vehicle_id));

        return $this->saved(__(':name saved.', ['name' => $technician->user->name]));
    }

    public function reorder(Request $request, ReorderTechnicians $reorderTechnicians): RedirectResponse
    {
        $request->validate(['order' => ['required', 'list', 'max:1000'], 'order.*' => ['integer', 'distinct']]);
        $reorderTechnicians->handle(array_values($request->collect('order')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all()));

        return $this->saved(__('Order of the technicians saved.'));
    }

    public function storeBlock(TechnicianBlockRequest $request, Technician $technician, SaveTechnicianBlock $saveTechnicianBlock, TechnicianTimes $times, Clock $clock): RedirectResponse
    {
        $block = $saveTechnicianBlock->handle($this->actor($request), $technician, null, $request->startsAt($clock), $request->endsAt($clock), $request->reason());

        return $this->blockSaved($technician, $block, $times);
    }

    public function updateBlock(TechnicianBlockRequest $request, Technician $technician, TechnicianBlock $block, SaveTechnicianBlock $saveTechnicianBlock, TechnicianTimes $times, Clock $clock): RedirectResponse
    {
        abort_unless($block->user_id === $technician->user_id, 404);
        $block = $saveTechnicianBlock->handle($this->actor($request), $technician, $block, $request->startsAt($clock), $request->endsAt($clock), $request->reason());

        return $this->blockSaved($technician, $block, $times);
    }

    public function destroyBlock(Technician $technician, TechnicianBlock $block, DeleteTechnicianBlock $deleteTechnicianBlock): RedirectResponse
    {
        abort_unless($block->user_id === $technician->user_id, 404);
        $deleteTechnicianBlock->handle($block);

        return $this->saved(__(':name can be booked in that time again.', ['name' => $technician->user->name]));
    }

    /**
     * Jobs booked in the time stay, so say that there are some.
     */
    private function blockSaved(Technician $technician, TechnicianBlock $block, TechnicianTimes $times): RedirectResponse
    {
        $jobs = $times->bookings([$technician->user_id], $block->starts_at, $block->ends_at)->count();

        if ($jobs === 0) {
            return $this->saved(__('Saved. :name cannot be booked in that time.', ['name' => $technician->user->name]));
        }

        Inertia::flash('toast', ['type' => 'warning', 'message' => trans_choice(
            'Saved, but :name already has :count job in that time. Move or cancel it in the calendar.|Saved, but :name already has :count jobs in that time. Move or cancel them in the calendar.',
            $jobs,
            ['name' => $technician->user->name, 'count' => $jobs],
        )]);

        return to_route('scheduling.technicians.index');
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('scheduling.technicians.index');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
