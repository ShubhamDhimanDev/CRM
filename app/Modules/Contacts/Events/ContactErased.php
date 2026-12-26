<?php

namespace App\Modules\Contacts\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The personal data of a contact was erased (DES-0013), dispatched after the
 * transaction commits. Carries the id only; there is nothing else left.
 */
final readonly class ContactErased
{
    use Dispatchable;

    public function __construct(public int $contactId) {}
}
