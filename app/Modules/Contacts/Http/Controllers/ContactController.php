<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Actions\CreateContact;
use App\Modules\Contacts\Actions\DeleteContact;
use App\Modules\Contacts\Actions\SetContactCompany;
use App\Modules\Contacts\Actions\UpdateContact;
use App\Modules\Contacts\Contracts\ContactPanelRegistry;
use App\Modules\Contacts\Http\Requests\ContactRequest;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Providers\ContactsServiceProvider;
use App\Modules\Contacts\Queries\ContactDetails;
use App\Modules\Contacts\Queries\DuplicateCandidates;
use App\Modules\Contacts\Queries\ErasurePreview;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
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
    public function index(Request $request, ListQuery $listQuery, CustomFields $customFields, ListExport $listExport, ImporterRegistry $importers): Response
    {
        $user = $this->actor($request);

        return Inertia::render('contacts/index', [
            ...$listQuery->page($request, ContactsServiceProvider::LIST_KEY),
            'customFieldLayout' => $customFields->layoutFor(Contact::ALIAS),
            'can' => [
                'create' => $user->can('contacts.contact.create'),
                'export' => $listExport->isAllowed($user, ContactsServiceProvider::LIST_KEY),
                'chooseCompany' => $user->can(Company::VIEW_PERMISSION),
            ],
            'importer' => $importers->getForRecords($user, Contact::ALIAS)?->key(),
        ]);
    }

    /**
     * An old link to a merged contact leads to the one it was merged into.
     * Of an erased one only the documents that stay are left.
     */
    public function show(Request $request, Contact $contact, CustomFields $customFields, ContactPanelRegistry $panels, ContactDetails $details, DuplicateCandidates $duplicateCandidates, ErasurePreview $erasure): Response|RedirectResponse
    {
        $user = $this->actor($request);

        if ($contact->trashed()) {
            abort_if($contact->merged_into_id === null, 404);

            return to_route('contacts.show', $contact->merged_into_id);
        }

        Gate::authorize('view', $contact);

        if ($contact->isErased()) {
            return Inertia::render('contacts/erased', [
                'contact' => ['id' => $contact->id, 'displayName' => $contact->display_name, 'erasedAt' => $contact->erased_at?->toIso8601String()],
                'kept' => $erasure->kept($contact, $user),
            ]);
        }

        return Inertia::render('contacts/show', [
            'contact' => $details->handle($contact),
            'duplicates' => $this->duplicatesOf($contact, $user, $duplicateCandidates),
            'panels' => $panels->forContact($contact, $user),
            'customFieldLayout' => $customFields->layoutFor(Contact::ALIAS, $contact),
            'can' => [
                'update' => $user->can('update', $contact),
                'chooseCompany' => $user->can(Company::VIEW_PERMISSION),
                'viewCompany' => $contact->company !== null && $user->can('view', $contact->company),
                'delete' => $user->can('delete', $contact),
                'erase' => $user->can('erase', $contact),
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
     * @return list<array{id: int, displayName: string, email: string|null, phone: string|null, owner: string|null, matches: list<'email'|'phone'>, canMerge: bool}>
     */
    private function duplicatesOf(Contact $contact, User $user, DuplicateCandidates $duplicateCandidates): array
    {
        $mayMerge = $user->can('merge', $contact);

        return array_map(fn (array $candidate): array => [
            'id' => $candidate['contact']->id,
            'displayName' => $candidate['contact']->display_name,
            'email' => $candidate['contact']->email,
            'phone' => $candidate['contact']->phone,
            'owner' => $candidate['contact']->owner?->name,
            'matches' => $candidate['matches'],
            'canMerge' => $mayMerge && $user->can('merge', $candidate['contact']),
        ], $duplicateCandidates->handle($contact, $user));
    }

    /**
     * Company, custom field values and tags, when the form sent them.
     *
     * @throws ValidationException keyed `company_id` for a company the user may not see, which may not say that it exists
     */
    private function saveExtras(ContactRequest $request, User $user, Contact $contact): void
    {
        if ($request->has('company_id')) {
            $companyId = $request->filled('company_id') ? $request->integer('company_id') : null;

            if ($companyId !== null && $companyId !== $contact->company_id) {
                $company = Company::query()->find($companyId);

                if ($company === null || $user->cannot('view', $company)) {
                    throw ValidationException::withMessages(['company_id' => __('Choose a company from the list.')]);
                }
            }

            app(SetContactCompany::class)->handle($contact, $companyId);
        }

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
