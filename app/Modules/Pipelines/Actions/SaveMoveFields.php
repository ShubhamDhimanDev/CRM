<?php

namespace App\Modules\Pipelines\Actions;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use Illuminate\Validation\ValidationException;

/**
 * Saves the fields that come along with a stage change, before it, so one
 * request fills what the new stage requires and moves the deal (DES-0007
 * "Request / data flow"). Call it in the same transaction as the stage
 * change: a refused change then saves nothing. The caller authorises
 * `pipelines.deal.update`.
 */
class SaveMoveFields
{
    public function __construct(private readonly UpdateDeal $updateDeal) {}

    /**
     * @param  string|null  $value  Null leaves the deal's value
     * @param  array<string, mixed>  $customFields  Only the fields to change
     *
     * @throws ValidationException keyed `value` or `custom_fields.<key>`
     */
    public function handle(User $actor, Deal $deal, ?string $value, array $customFields): Deal
    {
        if ($value !== null) {
            $deal = $this->updateDeal->handle($actor, $deal, $deal->title, $value, $deal->priority);
        }

        if ($customFields !== []) {
            $deal->saveCustomFields($customFields, $actor, requiresAll: false);
        }

        return $deal;
    }
}
