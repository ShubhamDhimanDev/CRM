<?php

namespace App\Modules\Contacts\Actions;

use App\Modules\Contacts\Events\ContactUpdated;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Says which company a contact works for, or that it works for none
 * (DES-0026). Invoices issued before stay with the company they were issued
 * to. The caller authorises `update` on the contact and `view` on the company.
 */
class SetContactCompany
{
    public function __construct(private readonly EnsureContactNotErased $ensureNotErased) {}

    /**
     * @throws ValidationException keyed `contact` or `company_id`
     */
    public function handle(Contact $contact, ?int $companyId): Contact
    {
        return DB::transaction(function () use ($contact, $companyId): Contact {
            // The company first, so that it cannot be deleted meanwhile.
            if ($companyId !== null && Company::query()->lockForUpdate()->find($companyId) === null) {
                throw ValidationException::withMessages(['company_id' => __('This company was deleted.')]);
            }

            $contact = Contact::query()->lockForUpdate()->findOrFail($contact->id);
            $this->ensureNotErased->handle($contact->id);
            $contact->company_id = $companyId;

            if ($contact->isDirty()) {
                $contact->save();
                DB::afterCommit(fn () => ContactUpdated::dispatch($contact->id));
            }

            return $contact;
        });
    }
}
