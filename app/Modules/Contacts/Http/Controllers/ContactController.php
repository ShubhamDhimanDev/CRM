<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Actions\CreateContact;
use App\Modules\Contacts\Actions\DeleteContact;
use App\Modules\Contacts\Actions\UpdateContact;
use App\Modules\Contacts\Http\Requests\ContactRequest;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Providers\ContactsServiceProvider;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The contacts list, the contact page and the contact form's writes
 * (DES-0007 "Contacts"; pages in TASK-0068). The list runs through
 * `ListQuery`, so an `own` user only ever sees their own contacts (and
 * those visible through a contributor, K5); the record routes use
 * `ContactPolicy`. A form's details, custom field values and tags are saved
 * in one transaction.
 */
class ContactController extends Controller
{
    public function index(Request $request, ListQuery $listQuery, CustomFields $customFields): Response
    {
        $user = $this->actor($request);

        return Inertia::render('contacts/index', [
            ...$listQuery->page($request, ContactsServiceProvider::LIST_KEY),
            'customFieldLayout' => $customFields->layoutFor(Contact::ALIAS),
            'can' => ['create' => $user->can('contacts.contact.create')],
        ]);
    }

    public function show(Request $request, Contact $contact, CustomFields $customFields): Response
    {
        $user = $this->actor($request);
        Gate::authorize('view', $contact);

        $contact->load(['owner:id,name', 'team:id,name', 'tags']);

        return Inertia::render('contacts/show', [
            'contact' => [
                'id' => $contact->id,
                'firstName' => $contact->first_name,
                'lastName' => $contact->last_name,
                'displayName' => $contact->display_name,
                'email' => $contact->email,
                'phone' => $contact->phone,
                'phoneE164' => $contact->phone_e164,
                'addressLine1' => $contact->address_line1,
                'addressLine2' => $contact->address_line2,
                'locality' => $contact->locality,
                'region' => $contact->region,
                'postcode' => $contact->postcode,
                'countryCode' => $contact->country_code,
                'owner' => $contact->owner === null ? null : ['id' => $contact->owner->id, 'name' => $contact->owner->name],
                'team' => $contact->team === null ? null : ['id' => $contact->team->id, 'name' => $contact->team->name],
                'createdAt' => $contact->created_at?->toIso8601String(),
                'customFields' => $contact->customFields(),
                'tags' => $contact->tags->map(fn ($tag): array => ['id' => $tag->id, 'name' => $tag->name, 'colour' => $tag->colour])->values()->all(),
            ],
            'customFieldLayout' => $customFields->layoutFor(Contact::ALIAS, $contact),
            'can' => [
                'update' => $user->can('update', $contact),
                'delete' => $user->can('delete', $contact),
            ],
        ]);
    }

    public function store(ContactRequest $request, CreateContact $createContact): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('contacts.contact.create');

        $contact = DB::transaction(function () use ($request, $user, $createContact): Contact {
            $contact = $createContact->handle($user, $request->toData());
            $this->saveExtras($request, $user, $contact);

            return $contact;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':contact created.', ['contact' => $contact->display_name])]);

        return to_route('contacts.show', $contact);
    }

    public function update(ContactRequest $request, Contact $contact, UpdateContact $updateContact): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('update', $contact);

        $contact = DB::transaction(function () use ($request, $user, $contact, $updateContact): Contact {
            $contact = $updateContact->handle($user, $contact, $request->toData());
            $this->saveExtras($request, $user, $contact);

            return $contact;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':contact saved.', ['contact' => $contact->display_name])]);

        return to_route('contacts.show', $contact);
    }

    public function destroy(Request $request, Contact $contact, DeleteContact $deleteContact): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('delete', $contact);

        $deleteContact->handle($user, $contact);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':contact deleted.', ['contact' => $contact->display_name])]);

        return to_route('contacts.index');
    }

    /**
     * Custom field values and tags, when the form sent them.
     */
    private function saveExtras(ContactRequest $request, User $user, Contact $contact): void
    {
        $values = $request->customFieldValues();

        if ($values !== null) {
            $contact->saveCustomFields($values, $user);
        }

        $tags = $request->tagNames();

        if ($tags !== null) {
            $contact->syncTags($tags, $user);
        }
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
