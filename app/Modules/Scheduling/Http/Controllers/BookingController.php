<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Scheduling\Actions\CancelBooking;
use App\Modules\Scheduling\Actions\CompleteJob;
use App\Modules\Scheduling\Actions\CreateBooking;
use App\Modules\Scheduling\Actions\LeaveForJob;
use App\Modules\Scheduling\Actions\RescheduleBooking;
use App\Modules\Scheduling\Actions\UpdateBookingDetails;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Http\Requests\BookingDetailsRequest;
use App\Modules\Scheduling\Http\Requests\BookingRequest;
use App\Modules\Scheduling\Http\Requests\BookingSlotRequest;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\BookingTimes;
use App\Modules\Scheduling\Queries\BookingView;
use App\Modules\Scheduling\Queries\ServiceAddress;
use App\Modules\Scheduling\Queries\WindowChoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Books a job from a deal, shows it, and moves, cancels and completes it
 * (DES-0010, TASK-0129, TASK-0132). The record routes use `BookingPolicy`.
 */
class BookingController extends Controller
{
    public function create(Request $request, Deal $deal, WindowChoices $choices, ServiceAddress $serviceAddress): Response|RedirectResponse
    {
        Gate::authorize(Booking::CREATE_PERMISSION);
        Gate::authorize('view', $deal);

        if ($deal->status !== DealStatus::Open) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Jobs can only be booked while the deal is open.')]);

            return to_route('deals.show', $deal);
        }

        return Inertia::render('scheduling/book', [
            'deal' => ['id' => $deal->id, 'title' => $deal->title, 'customer' => $deal->contact->display_name],
            'details' => fn (): array => $serviceAddress->of($deal)->columns(),
            'choices' => fn (): array => $choices->forForm($this->day($request, 'from')),
            'chosen' => $this->chosen($request),
        ]);
    }

    public function store(BookingRequest $request, Deal $deal, CreateBooking $createBooking, BookingTimes $times): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize(Booking::CREATE_PERMISSION);
        Gate::authorize('view', $deal);

        $booking = $createBooking->handle($user, $deal, $request->slot(), $request->details());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Job booked for :time.', ['time' => $times->of($booking)])]);

        // The job belongs to the deal's owner, so not everybody who can book it can open it.
        return $user->can('view', $booking) ? to_route('scheduling.bookings.show', $booking) : to_route('deals.show', $deal);
    }

    public function show(Request $request, Booking $booking, BookingView $view, CustomFields $customFields): Response
    {
        $user = $this->actor($request);
        Gate::authorize('view', $booking);
        $isScheduled = $booking->status === BookingStatus::Scheduled;

        return Inertia::render('scheduling/booking', [
            'booking' => $view->page($booking, $user),
            'customFieldLayout' => $customFields->layoutFor(Deal::ALIAS, $booking->deal),
            'can' => [
                'update' => $isScheduled && $user->can('update', $booking),
                'complete' => $isScheduled && $user->can('complete', $booking),
            ],
        ]);
    }

    public function update(BookingDetailsRequest $request, Booking $booking, UpdateBookingDetails $updateBookingDetails): RedirectResponse
    {
        Gate::authorize('update', $booking);

        $updateBookingDetails->handle($booking, $request->details());

        return $this->done($booking, __('Address and notes saved.'));
    }

    public function editTime(Request $request, Booking $booking, WindowChoices $choices, BookingTimes $times): Response|RedirectResponse
    {
        Gate::authorize('update', $booking);

        if ($booking->status !== BookingStatus::Scheduled) {
            return to_route('scheduling.bookings.show', $booking);
        }

        return Inertia::render('scheduling/move', [
            'booking' => [
                'id' => $booking->id,
                'title' => $booking->deal->title,
                'time' => $times->of($booking),
                'technician' => ['id' => $booking->technician->id, 'name' => $booking->technician->name],
            ],
            'choices' => fn (): array => $choices->forForm($this->day($request, 'from') ?? $booking->local_date, $booking->id),
        ]);
    }

    public function updateTime(BookingSlotRequest $request, Booking $booking, RescheduleBooking $rescheduleBooking, BookingTimes $times): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $booking);

        $booking = $rescheduleBooking->handle($user, $booking, $request->slot());

        return $this->done($booking, __('The job is on :time now.', ['time' => $times->of($booking)]));
    }

    public function cancel(Request $request, Booking $booking, CancelBooking $cancelBooking): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $booking);
        $request->validate(['reason' => ['nullable', 'string', 'max:'.CancelBooking::REASON_MAX]]);

        $cancelBooking->handle($user, $booking, $request->filled('reason') ? $request->string('reason')->trim()->toString() : null);

        return $this->done($booking, __('Job cancelled.'));
    }

    public function leave(Request $request, Booking $booking, LeaveForJob $leaveForJob): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('complete', $booking);
        $request->validate(['minutes' => ['nullable', 'integer', 'min:'.LeaveForJob::MINUTES_MIN, 'max:'.LeaveForJob::MINUTES_MAX]]);

        $leaveForJob->handle($user, $booking, $request->filled('minutes') ? $request->integer('minutes') : null);

        return $this->done($booking, __('Marked as on the way.'));
    }

    public function complete(Request $request, Booking $booking, CompleteJob $completeJob): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('complete', $booking);
        $request->validate(['note' => ['nullable', 'string', 'max:'.CompleteJob::NOTE_MAX]]);

        $completeJob->handle($user, $booking, $request->filled('note') ? $request->string('note')->trim()->toString() : null);

        return $this->done($booking, __('Job done.'));
    }

    private function done(Booking $booking, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return Gate::allows('view', $booking) ? to_route('scheduling.bookings.show', $booking) : to_route('scheduling.my-jobs');
    }

    /**
     * The slot the calendar asks for in the address, so the form starts with it.
     *
     * @return array{technicianId: int, date: string, start: string}|null
     */
    private function chosen(Request $request): ?array
    {
        $date = $this->day($request, 'from');
        $start = $request->query('window');
        $technicianId = $request->integer('technician');

        return $date !== null && is_string($start) && $technicianId > 0 ? ['technicianId' => $technicianId, 'date' => $date, 'start' => $start] : null;
    }

    private function day(Request $request, string $key): ?string
    {
        return CalendarController::day($request->query($key));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
