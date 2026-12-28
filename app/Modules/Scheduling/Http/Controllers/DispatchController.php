<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Scheduling\Actions\DispatchBooking;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\DispatchBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who does which job of a day, with which vehicle and on which route
 * (DES-0022 "Dispatch"), for those who may change jobs.
 */
class DispatchController extends Controller
{
    public function index(Request $request, RecordVisibility $visibility, DispatchBoard $board): Response
    {
        $user = $this->actor($request);
        abort_unless($visibility->permits($user, Booking::VIEW_PERMISSION) && $visibility->permits($user, Booking::UPDATE_PERMISSION), 403);

        return Inertia::render('scheduling/dispatch', ['board' => $board->handle($user, CalendarController::day($request->query('date')))]);
    }

    public function update(Request $request, Booking $booking, DispatchBooking $dispatchBooking): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $booking);
        $request->validate(['technician_id' => ['required', 'integer'], 'vehicle_id' => ['nullable', 'integer']]);

        $booking = $dispatchBooking->handle($user, $booking, $request->integer('technician_id'), $request->filled('vehicle_id') ? $request->integer('vehicle_id') : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The job is with :name.', ['name' => $booking->technician->name])]);

        return to_route('scheduling.dispatch', ['date' => $booking->local_date]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
