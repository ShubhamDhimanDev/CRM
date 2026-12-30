<?php

namespace App\Modules\Activities\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Nobody answered a customer's call to the business number (DES-0034, #13).
 * Dispatched after commit; the `PhoneCall` names the number, and the contact
 * and their open record when it is known.
 */
class CustomerCallMissed
{
    use Dispatchable;

    public function __construct(public readonly int $phoneCallId) {}
}
