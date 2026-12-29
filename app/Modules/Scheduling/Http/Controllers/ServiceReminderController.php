<?php

namespace App\Modules\Scheduling\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Scheduling\Actions\DismissServiceReminder;
use App\Modules\Scheduling\Actions\SaveServiceReminder;
use App\Modules\Scheduling\Http\Requests\ServiceReminderRequest;
use App\Modules\Scheduling\Models\ServiceReminder;
use App\Modules\Scheduling\Queries\BookingTimes;
use App\Modules\Scheduling\Queries\ServiceReminderRows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The next services of what customers own (DES-0028). Whoever may change a
 * contact may change its reminders.
 */
class ServiceReminderController extends Controller
{
    public function index(Request $request, RecordVisibility $visibility, ServiceReminderRows $rows): Response
    {
        $user = $this->actor($request);
        abort_unless($visibility->permits($user, ServiceReminder::UPDATE_PERMISSION), 403);
        $show = $request->query('show');
        $show = in_array($show, [ServiceReminderRows::LATER, ServiceReminderRows::CLOSED], true) ? $show : ServiceReminderRows::DUE;

        return Inertia::render('scheduling/service-reminders', [
            'show' => $show,
            'dueWithinDays' => ServiceReminderRows::DUE_WITHIN_DAYS,
            'reminders' => $rows->page($user, $show),
        ]);
    }

    public function store(ServiceReminderRequest $request, Contact $contact, SaveServiceReminder $saveReminder, BookingTimes $times): RedirectResponse
    {
        Gate::authorize('update', $contact);
        $reminder = $saveReminder->add(
            $this->actor($request),
            $contact,
            $request->filled('company_asset_id') ? $request->integer('company_asset_id') : null,
            $request->string('vehicle')->toString(),
            $request->string('due_on')->toString(),
        );

        return $this->done($reminder, __('The next service is planned for :day.', ['day' => $times->day($reminder->due_on)]));
    }

    public function update(ServiceReminderRequest $request, ServiceReminder $reminder, SaveServiceReminder $saveReminder, BookingTimes $times): RedirectResponse
    {
        Gate::authorize('update', $reminder);
        $reminder = $saveReminder->move($reminder, $request->string('due_on')->toString());

        return $this->done($reminder, __('The next service is planned for :day.', ['day' => $times->day($reminder->due_on)]));
    }

    public function dismiss(Request $request, ServiceReminder $reminder, DismissServiceReminder $dismissReminder): RedirectResponse
    {
        Gate::authorize('update', $reminder);
        $dismissReminder->handle($this->actor($request), $reminder);

        return $this->done($reminder, __('The reminder is closed.'));
    }

    /**
     * Back to where it was changed: the list, the contact or the company.
     */
    private function done(ServiceReminder $reminder, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->back(fallback: route('contacts.show', $reminder->contact_id));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
