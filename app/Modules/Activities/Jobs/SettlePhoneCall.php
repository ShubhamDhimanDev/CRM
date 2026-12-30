<?php

namespace App\Modules\Activities\Jobs;

use App\Modules\Activities\Actions\EndPhoneCall;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ends a call whose result did not arrive a minute after it was over
 * (DES-0034): nobody was connected, so a customer's call was missed.
 */
class SettlePhoneCall implements ShouldQueue
{
    use Queueable;

    public const int DELAY_SECONDS = 60;

    public function __construct(public int $phoneCallId)
    {
        $this->onQueue(QueueName::Integrations->value);
        $this->delay(self::DELAY_SECONDS);
    }

    public function handle(EndPhoneCall $endPhoneCall): void
    {
        $call = PhoneCall::query()->find($this->phoneCallId);

        if ($call !== null) {
            $endPhoneCall->handle($call, $call->direction === CallDirection::Inbound ? CallOutcome::NoAnswer : null);
        }
    }
}
