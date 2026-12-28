<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\BookingView;
use App\Modules\Scheduling\Queries\CalendarRange;
use App\Modules\Scheduling\Queries\JobsOfTechnician;
use App\Modules\Scheduling\Queries\RouteOfDay;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The calendar and the technician's own list of jobs (DES-0010 "Calendar",
 * TASK-0131, TASK-0132).
 */
class CalendarController extends Controller
{
    /**
     * How many days after today the list of jobs shows.
     */
    private const int DAYS_AHEAD = 7;

    public function __construct(private readonly RecordVisibility $visibility) {}

    public function index(Request $request, CalendarRange $calendarRange): Response
    {
        $user = $this->viewer($request);

        return Inertia::render('scheduling/calendar', [
            'calendar' => $calendarRange->handle(
                $user,
                $request->query('view') === 'day' ? 'day' : 'week',
                self::day($request->query('date')),
                $this->ids($request->query('technicians')),
                $request->boolean('cancelled'),
            ),
            'canBook' => $user->can(Booking::CREATE_PERMISSION),
        ]);
    }

    public function myJobs(Request $request, JobsOfTechnician $jobsOfTechnician, BookingView $view, RouteOfDay $routeOfDay, Clock $clock): Response
    {
        $user = $this->viewer($request);
        $today = $clock->localDate($clock->now());
        $row = fn (Booking $booking): array => $view->row($booking, $user);

        return Inertia::render('scheduling/my-jobs', [
            'today' => $today,
            'jobs' => $jobsOfTechnician->between($user, $today, $clock->addDays($today, self::DAYS_AHEAD))->map($row)->values()->all(),
            'route' => $routeOfDay->of($jobsOfTechnician->on($user, $today)),
            'done' => $jobsOfTechnician->doneOn($user, $today)->map($row)->values()->all(),
            'late' => $jobsOfTechnician->lateBefore($user, $today)->map($row)->values()->all(),
        ]);
    }

    /**
     * A day from the address, or null when it is none.
     */
    public static function day(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return null;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    /**
     * @return list<int>
     */
    private function ids(mixed $value): array
    {
        $ids = is_array($value) ? array_slice($value, 0, 200) : [];

        return array_values(array_map(intval(...), array_filter($ids, fn (mixed $id): bool => is_string($id) && ctype_digit($id))));
    }

    /**
     * Somebody who can see at least some booked jobs.
     */
    private function viewer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->visibility->permits($user, Booking::VIEW_PERMISSION), 403);

        return $user;
    }
}
