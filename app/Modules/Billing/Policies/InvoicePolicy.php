<?php

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Contracts\RecordVisibility;

/**
 * Record checks for invoices (ADR-0009, DES-0011 "Authorization & tenancy"):
 * each scoped permission at the user's scope. Whether the status allows a
 * change is up to the Actions.
 */
class InvoicePolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Invoice $invoice): bool
    {
        return $this->visibility->allows($user, Invoice::VIEW_PERMISSION, $invoice);
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->visibility->allows($user, Invoice::UPDATE_PERMISSION, $invoice);
    }

    public function issue(User $user, Invoice $invoice): bool
    {
        return $this->visibility->allows($user, Invoice::ISSUE_PERMISSION, $invoice);
    }

    public function send(User $user, Invoice $invoice): bool
    {
        return $this->visibility->allows($user, Invoice::SEND_PERMISSION, $invoice);
    }

    public function void(User $user, Invoice $invoice): bool
    {
        return $this->visibility->allows($user, Invoice::VOID_PERMISSION, $invoice);
    }
}
