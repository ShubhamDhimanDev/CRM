<?php

namespace App\Modules\Contacts\Actions;

use App\Modules\Contacts\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Soft-deletes a company nobody works for any more (DES-0026). Invoices keep
 * its name. The caller authorises `delete` on the company.
 */
class DeleteCompany
{
    /**
     * @throws ValidationException keyed `company`
     */
    public function handle(Company $company): void
    {
        DB::transaction(function () use ($company): void {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $count = $company->contacts()->count();

            if ($count > 0) {
                throw ValidationException::withMessages(['company' => trans_choice('This company still has :count contact. Take it out of the company first.|This company still has :count contacts. Take them out of the company first.', $count, ['count' => $count])]);
            }

            $company->delete();
        });
    }
}
