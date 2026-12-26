<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Actions\EraseContact;
use App\Modules\Contacts\Http\Requests\EraseContactRequest;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\DuplicateCandidates;
use App\Modules\Contacts\Queries\ErasurePreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page that erases the personal data of a contact (DES-0013, TASK-0152).
 * Its routes ask for the password again.
 */
class ContactErasureController extends Controller
{
    public function show(Request $request, Contact $contact, ErasurePreview $preview, DuplicateCandidates $duplicateCandidates): Response|RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('erase', $contact);

        if ($contact->isErased()) {
            return to_route('contacts.show', $contact);
        }

        return Inertia::render('contacts/erase', [
            'contact' => ['id' => $contact->id, 'displayName' => $contact->display_name],
            ...$preview->handle($contact, $user),
            'duplicates' => array_map(fn (array $candidate): array => [
                'id' => $candidate['contact']->id,
                'displayName' => $candidate['contact']->display_name,
            ], $duplicateCandidates->handle($contact, $user)),
        ]);
    }

    public function destroy(EraseContactRequest $request, Contact $contact, EraseContact $eraseContact): RedirectResponse
    {
        Gate::authorize('erase', $contact);

        $eraseContact->handle($this->actor($request), $contact);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The personal data was erased.')]);

        return to_route('contacts.show', $contact);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
