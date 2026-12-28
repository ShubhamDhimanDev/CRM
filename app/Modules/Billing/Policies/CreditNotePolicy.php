<?php

namespace App\Modules\Billing\Policies;

use App\Models\User;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Contracts\RecordVisibility;

/**
 * Record checks for credit notes (DES-0023): seeing and sending one goes with
 * the invoice permissions; crediting and voiding have their own. Whether the
 * invoice allows it is up to the Actions.
 */
class CreditNotePolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, CreditNote $creditNote): bool
    {
        return $this->visibility->allows($user, Invoice::VIEW_PERMISSION, $creditNote);
    }

    /**
     * Its page shows the invoice, so the user must see that too.
     */
    public function create(User $user, Invoice $invoice): bool
    {
        return $this->visibility->allows($user, Invoice::VIEW_PERMISSION, $invoice)
            && $this->visibility->allows($user, CreditNote::ISSUE_PERMISSION, $invoice);
    }

    public function send(User $user, CreditNote $creditNote): bool
    {
        return $this->visibility->allows($user, Invoice::SEND_PERMISSION, $creditNote);
    }

    public function void(User $user, CreditNote $creditNote): bool
    {
        return $this->visibility->allows($user, CreditNote::VOID_PERMISSION, $creditNote);
    }
}
