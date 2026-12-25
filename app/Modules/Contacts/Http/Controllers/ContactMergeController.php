<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Actions\MergeContacts;
use App\Modules\Contacts\Contracts\ContactMergeParticipant;
use App\Modules\Contacts\Contracts\ContactMergeParticipants;
use App\Modules\Contacts\Http\Requests\MergeContactRequest;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\ContactDetails;
use App\Modules\Platform\Contracts\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Compares two contacts and merges another one into the one of the route
 * (DES-0007 "Duplicates and merge", TASK-0061, TASK-0078). Both need
 * `contacts.contact.merge` and update access.
 */
class ContactMergeController extends Controller
{
    /**
     * Both contacts side by side. A merged one leads to its survivor, so the
     * browser's back button after a merge ends there too.
     */
    public function show(Contact $contact, Contact $other, ContactDetails $details, CustomFields $customFields, ContactMergeParticipants $participants): Response|RedirectResponse
    {
        abort_if($contact->id === $other->id, 404);

        if ($contact->trashed() || $other->trashed()) {
            return to_route('contacts.show', $contact);
        }

        Gate::authorize('merge', $contact);
        Gate::authorize('merge', $other);

        return Inertia::render('contacts/merge', [
            'contacts' => array_map(fn (Contact $side): array => [
                ...$details->handle($side),
                'customFieldLayout' => $customFields->layoutFor(Contact::ALIAS, $side),
                'moves' => array_map(fn (ContactMergeParticipant $participant): array => [
                    'label' => $participant->label(),
                    'count' => $participant->count($side),
                ], $participants->all()),
            ], [$contact, $other]),
        ]);
    }

    /**
     * @throws ValidationException keyed `contact` for a contact the user may not merge, which may not say that it exists
     */
    public function store(MergeContactRequest $request, Contact $contact, MergeContacts $mergeContacts): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('merge', $contact);

        $merged = Contact::query()->find($request->integer('contact'));

        if ($merged === null || $user->cannot('merge', $merged)) {
            throw ValidationException::withMessages(['contact' => __('Choose a contact you may edit.')]);
        }

        $survivor = $mergeContacts->handle($user, $contact, $merged, $request->choices());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':merged is now part of :contact.', ['merged' => $merged->display_name, 'contact' => $survivor->display_name])]);

        return to_route('contacts.show', $survivor);
    }
}
