<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Actions\AllowMarketing;
use App\Modules\Communications\Actions\OptOutOfMarketing;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Whether a contact gets follow-up emails, changed by a user who was asked to
 * (DES-0025).
 */
class ContactMarketingController extends Controller
{
    public function update(Request $request, Contact $contact, OptOutOfMarketing $optOut, AllowMarketing $allowMarketing): RedirectResponse
    {
        Gate::authorize('update', $contact);
        $request->validate(['allowed' => ['required', 'boolean']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $isAllowed = $request->boolean('allowed');

        if ($isAllowed) {
            $allowMarketing->handle($user, $contact);
        } else {
            $optOut->byUser($user, $contact);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $isAllowed
            ? __(':contact gets follow-up messages again.', ['contact' => $contact->display_name])
            : __(':contact gets no more follow-up messages.', ['contact' => $contact->display_name]),
        ]);

        return to_route('contacts.show', $contact);
    }
}
