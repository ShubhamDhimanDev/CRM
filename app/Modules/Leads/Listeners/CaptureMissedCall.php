<?php

namespace App\Modules\Leads\Listeners;

use App\Modules\Activities\Events\CustomerCallMissed;
use App\Modules\Activities\Models\PhoneCall;
use App\Modules\Leads\Actions\CapturePhoneLead;
use App\Modules\Leads\LeadsModule;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * Makes a lead of a call nobody answered (DES-0034, #13), unless the caller
 * has an open deal: then its owner is told instead.
 */
class CaptureMissedCall implements ShouldQueueAfterCommit
{
    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 60];

    public function __construct(
        private readonly CapturePhoneLead $capturePhoneLead,
        private readonly ModuleRegistry $modules,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Default->value;
    }

    public function handle(CustomerCallMissed $event): void
    {
        $call = PhoneCall::query()->find($event->phoneCallId);

        if ($call === null || $call->context_id !== null || ! $this->modules->isEnabled(LeadsModule::key())) {
            return;
        }

        $this->capturePhoneLead->handle(
            "call:{$call->provider}:{$call->external_id}",
            $call->phone,
            __('Missed call from :phone', ['phone' => $call->phone]),
            $call->started_at,
            contactId: $call->contact_id,
        );
    }
}
