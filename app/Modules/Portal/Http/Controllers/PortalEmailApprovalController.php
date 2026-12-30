<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Portal\Actions\ApprovePortalEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * A member of staff opens the portal for a new address (DES-0031 P13).
 */
class PortalEmailApprovalController extends Controller
{
    public function store(Request $request, Contact $contact, ApprovePortalEmail $approvePortalEmail): RedirectResponse
    {
        Gate::authorize('view', $contact);
        $request->validate(['email' => ['required', 'string', 'max:255']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $approvePortalEmail->handle($user, $contact, $request->string('email')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':contact can use the customer portal with this address.', ['contact' => $contact->display_name])]);

        return to_route('contacts.show', $contact);
    }
}
