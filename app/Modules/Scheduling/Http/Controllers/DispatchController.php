<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AddSecurityHeaders;
use App\Models\User;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Scheduling\Actions\DispatchBooking;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\DispatchBoard;
use App\Modules\Scheduling\Queries\DispatchMap;
use App\Modules\Scheduling\Queries\MapProviders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Who does which job of a day, with which vehicle and on which route
 * (DES-0022 "Dispatch"), for those who may change jobs.
 */
class DispatchController extends Controller
{
    private const string MAP_PAGE = 'scheduling/dispatch-map';

    public function __construct(private readonly RecordVisibility $visibility) {}

    public function index(Request $request, DispatchBoard $board, MapProviders $maps): Response
    {
        $user = $this->dispatcher($request);
        $hasMap = $maps->connected() !== null;

        return Inertia::render('scheduling/dispatch', [
            'board' => $board->handle($user, CalendarController::day($request->query('date'))),
            'hasMap' => $hasMap,
            'connectMapUrl' => ! $hasMap && $user->can('integrations.connection.manage') ? route('integrations.connections.index', absolute: false) : null,
        ]);
    }

    /**
     * The same day on a map (DES-0041). The browser has to load this page in
     * full: only then may it load the scripts of the map service.
     */
    public function map(Request $request, DispatchBoard $board, DispatchMap $map, MapProviders $maps): HttpResponse|Response
    {
        $user = $this->dispatcher($request);
        $provider = $maps->connected();
        $setup = $provider?->setup();

        if ($provider === null || $setup === null) {
            return to_route('scheduling.dispatch', $request->only('date'));
        }

        if ($request->hasHeader('X-Inertia') && $request->header('X-Inertia-Partial-Component') !== self::MAP_PAGE) {
            return Inertia::location($request->fullUrl());
        }

        AddSecurityHeaders::allowSources($request, $setup->pageSources);
        $day = $board->handle($user, CalendarController::day($request->query('date')));

        return Inertia::render(self::MAP_PAGE, [
            'board' => $day,
            'setup' => ['browserKey' => $setup->browserKey, 'mapId' => $setup->mapId],
            'map' => Inertia::defer(fn (): array => $map->handle($provider, $day)),
        ]);
    }

    public function update(Request $request, Booking $booking, DispatchBooking $dispatchBooking): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $booking);
        $request->validate(['technician_id' => ['required', 'integer'], 'vehicle_id' => ['nullable', 'integer'], 'on_map' => ['boolean']]);

        $booking = $dispatchBooking->handle($user, $booking, $request->integer('technician_id'), $request->filled('vehicle_id') ? $request->integer('vehicle_id') : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The job is with :name.', ['name' => $booking->technician->name])]);

        return to_route($request->boolean('on_map') ? 'scheduling.dispatch.map' : 'scheduling.dispatch', ['date' => $booking->local_date]);
    }

    private function dispatcher(Request $request): User
    {
        $user = $this->actor($request);
        abort_unless($this->visibility->permits($user, Booking::VIEW_PERMISSION) && $this->visibility->permits($user, Booking::UPDATE_PERMISSION), 403);

        return $user;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
