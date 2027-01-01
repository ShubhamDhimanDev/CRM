<?php

namespace App\Modules\Communications\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Communications\Actions\AllowEmailAgain;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * The address of a contact that emails came back from (DES-0039).
 */
class BouncedEmailController extends Controller
{
    /**
     * @throws ValidationException keyed `email` when the email service keeps the address blocked
     */
    public function destroy(Request $request, Contact $contact, AllowEmailAgain $allowEmailAgain): RedirectResponse
    {
        Gate::authorize('update', $contact);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $allowEmailAgain->handle($user, $contact);
        } catch (MessageNotDelivered $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The CRM writes to :contact by email again.', ['contact' => $contact->display_name])]);

        return to_route('contacts.show', $contact);
    }
}
