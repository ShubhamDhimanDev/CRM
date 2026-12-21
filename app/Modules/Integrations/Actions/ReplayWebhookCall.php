<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Jobs\ProcessWebhookCall;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use Illuminate\Support\Facades\DB;

/**
 * Handles a `failed` or `ignored` webhook again (DES-0004 "Replay"). It was
 * verified when it arrived, so it is not verified again. The caller
 * authorises `integrations.connection.manage`.
 */
class ReplayWebhookCall
{
    public function __construct(private readonly ActiveConnection $connections) {}

    /**
     * @return bool Whether it was queued; false when it is waiting or handled already, or its module is still switched off
     */
    public function handle(WebhookCall $call): bool
    {
        return DB::transaction(function () use ($call): bool {
            $call = WebhookCall::query()->lockForUpdate()->findOrFail($call->id);

            if (! $call->status->isReplayable() || ! $this->connections->isSwitchedOn($call->provider)) {
                return false;
            }

            $call->update(['status' => WebhookStatus::Received, 'last_error' => null]);
            ProcessWebhookCall::dispatch($call->id);

            return true;
        });
    }
}
