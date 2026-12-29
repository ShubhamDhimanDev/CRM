<?php

namespace App\Modules\Contacts\Policies;

use App\Models\User;
use App\Modules\Contacts\Models\Company;
use App\Modules\Platform\Contracts\RecordVisibility;

/**
 * Record checks for companies (DES-0026). Viewing is also allowed through a
 * contact of the company; changing it, its people and its assets is not.
 */
class CompanyPolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Company $company): bool
    {
        return $company->isViewableBy($user);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->visibility->allows($user, Company::UPDATE_PERMISSION, $company);
    }

    public function delete(User $user, Company $company): bool
    {
        return $this->visibility->allows($user, Company::DELETE_PERMISSION, $company);
    }

    /**
     * Payment terms, credit limit and hold.
     */
    public function setTerms(User $user, Company $company): bool
    {
        return $user->can(Company::TERMS_PERMISSION) && $this->view($user, $company);
    }
}
