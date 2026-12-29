<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Actions\DeleteCompany;
use App\Modules\Contacts\Actions\SaveCompany;
use App\Modules\Contacts\Actions\SetCompanyTerms;
use App\Modules\Contacts\Actions\SetContactCompany;
use App\Modules\Contacts\Contracts\CompanyPanelRegistry;
use App\Modules\Contacts\Http\Requests\CompanyRequest;
use App\Modules\Contacts\Http\Requests\CompanyTermsRequest;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\CompanyAssets;
use App\Modules\Contacts\Queries\CompanyDetails;
use App\Modules\Contacts\Queries\CompanyList;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The companies list, the company page and what is changed there: details,
 * payment terms and people (DES-0026). `CompanyAssetController` has what the
 * company owns.
 */
class CompanyController extends Controller
{
    public function index(Request $request, ListQuery $listQuery, CustomFields $customFields): Response
    {
        $user = $this->actor($request);

        return Inertia::render('contacts/companies/index', [
            ...$listQuery->page($request, CompanyList::KEY),
            'customFieldLayout' => $customFields->layoutFor(Company::ALIAS),
            'can' => ['create' => $user->can(Company::CREATE_PERMISSION)],
        ]);
    }

    public function show(Request $request, Company $company, CompanyDetails $details, CompanyAssets $assets, CompanyPanelRegistry $panels, CustomFields $customFields): Response
    {
        $user = $this->actor($request);
        Gate::authorize('view', $company);

        return Inertia::render('contacts/companies/show', [
            'company' => $details->handle($company),
            'contacts' => $details->contacts($company, $user),
            'assets' => $assets->of($company),
            'assetLabels' => $assets->labels()->toArray(),
            'panels' => $panels->forCompany($company, $user),
            'customFieldLayout' => $customFields->layoutFor(Company::ALIAS, $company),
            'assetFieldLayout' => $customFields->layoutFor(CompanyAsset::ALIAS),
            'can' => [
                'update' => $user->can('update', $company),
                'delete' => $user->can('delete', $company),
                'setTerms' => $user->can('setTerms', $company),
            ],
        ]);
    }

    public function store(CompanyRequest $request, SaveCompany $saveCompany): RedirectResponse
    {
        Gate::authorize(Company::CREATE_PERMISSION);
        $company = $this->save($request, $saveCompany, null);

        $this->toast(__(':company created.', ['company' => $company->name]));

        return to_route('companies.show', $company);
    }

    public function update(CompanyRequest $request, Company $company, SaveCompany $saveCompany): RedirectResponse
    {
        Gate::authorize('update', $company);
        $company = $this->save($request, $saveCompany, $company);

        $this->toast(__(':company saved.', ['company' => $company->name]));

        return to_route('companies.show', $company);
    }

    public function updateTerms(CompanyTermsRequest $request, Company $company, SetCompanyTerms $setCompanyTerms): RedirectResponse
    {
        Gate::authorize('setTerms', $company);

        $setCompanyTerms->handle($company, $request->dueDays(), $request->creditLimit(), $request->boolean('is_on_hold'), $request->holdReason());

        $this->toast(__('Payment terms saved.'));

        return to_route('companies.show', $company);
    }

    public function destroy(Company $company, DeleteCompany $deleteCompany): RedirectResponse
    {
        Gate::authorize('delete', $company);

        $deleteCompany->handle($company);

        $this->toast(__(':company deleted.', ['company' => $company->name]));

        return to_route('companies.index');
    }

    /**
     * Adds a contact the user may change; one of another company moves here.
     *
     * @throws ValidationException keyed `contact_id`, which may not say that the contact exists
     */
    public function addContact(Request $request, Company $company, SetContactCompany $setContactCompany): RedirectResponse
    {
        $user = $this->actor($request);
        Gate::authorize('view', $company);
        $request->validate(['contact_id' => ['required', 'integer']], ['contact_id.required' => __('Choose a contact.')]);

        $contact = Contact::query()->find($request->integer('contact_id'));

        if ($contact === null || $user->cannot('update', $contact)) {
            throw ValidationException::withMessages(['contact_id' => __('Choose a contact you may edit.')]);
        }

        $setContactCompany->handle($contact, $company->id);

        $this->toast(__(':contact now belongs to :company.', ['contact' => $contact->display_name, 'company' => $company->name]));

        return to_route('companies.show', $company);
    }

    public function removeContact(Request $request, Company $company, Contact $contact, SetContactCompany $setContactCompany): RedirectResponse
    {
        $user = $this->actor($request);
        abort_if($contact->company_id !== $company->id, 404);
        Gate::authorize('update', $contact);

        $setContactCompany->handle($contact, null);

        $this->toast(__(':contact no longer belongs to :company.', ['contact' => $contact->display_name, 'company' => $company->name]));

        // The contact may have been the user's only way to the company.
        return $user->can('view', $company) ? to_route('companies.show', $company) : to_route('companies.index');
    }

    private function save(CompanyRequest $request, SaveCompany $saveCompany, ?Company $company): Company
    {
        $user = $this->actor($request);

        return DB::transaction(function () use ($request, $user, $saveCompany, $company): Company {
            $company = $saveCompany->handle($user, $company, $request->details());

            if (($values = $request->customFieldValues()) !== null) {
                $company->saveCustomFields($values, $user);
            }

            if (($tags = $request->tagNames()) !== null) {
                $company->syncTags($tags, $user);
            }

            return $company;
        });
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
