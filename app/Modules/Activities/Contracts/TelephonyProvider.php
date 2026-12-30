<?php

namespace App\Modules\Activities\Contracts;

use App\Modules\Activities\Data\CallNotStarted;
use App\Modules\Activities\Data\OutgoingCall;

/**
 * A cloud phone service (DES-0004, DES-0034, #12). Integrations supplies the
 * adapters and tags them with this contract; `Queries\Telephony` finds them.
 *
 * What becomes of a call arrives later, through `Actions\EndPhoneCall`;
 * calls from customers come in through `Actions\RecordIncomingCall`.
 */
interface TelephonyProvider
{
    /**
     * The provider's key.
     */
    public function key(): string;

    /**
     * Whether it is connected and switched on.
     */
    public function isAvailable(): bool;

    /**
     * Rings the user's own phone and connects the customer when they pick up.
     * The customer sees the number of the business.
     *
     * @return string The provider's id of the call
     *
     * @throws CallNotStarted with a reason staff may read
     */
    public function call(OutgoingCall $call): string;
}
