<?php

namespace App\Modules\Activities\Data;

/**
 * A call for a `Contracts\TelephonyProvider`. Both numbers are in E.164 form.
 */
final readonly class OutgoingCall
{
    /**
     * @param  int  $id  The `PhoneCall`, which the provider's answers have to name
     */
    public function __construct(
        public int $id,
        public string $userPhone,
        public string $customerPhone,
    ) {}
}
