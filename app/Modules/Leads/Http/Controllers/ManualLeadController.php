<?php

namespace App\Modules\Leads\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Leads\Actions\CaptureManualLead;
use App\Modules\Leads\Http\Requests\ManualLeadRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Adds a deal by hand (DES-0007 #14). It lives in Leads because a new deal
 * is a captured lead (K1), and Pipelines does not know Leads.
 */
class ManualLeadController extends Controller
{
    public function store(ManualLeadRequest $request, CaptureManualLead $captureManualLead): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('pipelines.deal.create');

        if ($request->contactId() !== null) {
            $contact = Contact::query()->find($request->contactId());

            if ($contact === null || $user->cannot('view', $contact)) {
                throw ValidationException::withMessages(['contact_id' => __('Choose a contact.')]);
            }
        }

        $captured = $captureManualLead->handle($user, $request->toData(), $request->payload());

        if ($user->cannot('view', $captured->deal)) {
            Inertia::flash('toast', $captured->isNewDeal
                ? ['type' => 'success', 'message' => __(':deal created. The assignment rules decided who gets it.', ['deal' => $captured->deal->title])]
                : ['type' => 'info', 'message' => __('This contact already has a recent open deal with someone else. Your entry was added to it.')]);

            return to_route('deals.index');
        }

        Inertia::flash('toast', $captured->isNewDeal
            ? ['type' => 'success', 'message' => __(':deal created.', ['deal' => $captured->deal->title])]
            : ['type' => 'info', 'message' => __('This contact already has a recent open deal. Your entry was added to it.')]);

        return to_route('deals.show', $captured->deal);
    }
}
