<?php

namespace App\Modules\Activities\Actions;

use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Models\PhoneCall;
use Carbon\CarbonImmutable;

/**
 * Notes that a customer calls the business number (DES-0034, #13). It is
 * found again when the provider reports the same call twice.
 */
class RecordIncomingCall
{
    /**
     * @param  string  $phone  The caller's number in E.164 form
     */
    public function handle(string $provider, string $externalId, string $phone, CarbonImmutable $startedAt): PhoneCall
    {
        return PhoneCall::query()->createOrFirst(
            ['provider' => $provider, 'external_id' => $externalId],
            ['direction' => CallDirection::Inbound, 'phone' => $phone, 'started_at' => $startedAt],
        );
    }
}
