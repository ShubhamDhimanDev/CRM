<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Jobs\SettlePhoneCall;
use App\Modules\Activities\Models\PhoneCall;

/**
 * Ends a call that is over without a word on whether anybody was connected.
 * The word may still come, so this waits a minute (DES-0034).
 */
class SettleUnreportedCall
{
    public function handle(PhoneCall $call): void
    {
        if ($call->ended_at === null) {
            SettlePhoneCall::dispatch($call->id)->afterCommit();
        }
    }
}
