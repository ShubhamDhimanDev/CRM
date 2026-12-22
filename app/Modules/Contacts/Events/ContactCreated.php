<?php

namespace App\Modules\Contacts\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A contact was created (DES-0007 "Domain events"), dispatched after the
 * transaction commits. Carries the id only.
 */
final readonly class ContactCreated
{
    use Dispatchable;

    public function __construct(public int $contactId) {}
}
