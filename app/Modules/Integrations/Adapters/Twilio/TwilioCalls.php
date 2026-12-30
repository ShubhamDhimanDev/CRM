<?php

namespace App\Modules\Integrations\Adapters\Twilio;

use App\Modules\Activities\Contracts\TelephonyProvider;
use App\Modules\Activities\Data\CallNotStarted;
use App\Modules\Activities\Data\OutgoingCall;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Queries\ActiveConnection;

/**
 * Calls customers with Twilio (DES-0034, #12).
 */
class TwilioCalls implements TelephonyProvider
{
    /**
     * Seconds the user's own phone rings. Longer, and its voicemail would
     * pick up and be connected to the customer.
     */
    private const int USER_RINGS = 20;

    private const int CUSTOMER_RINGS = 40;

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly TwilioApi $api,
    ) {}

    public function key(): string
    {
        return TwilioApi::KEY;
    }

    public function isAvailable(): bool
    {
        $connection = $this->connections->for(TwilioApi::KEY);

        return $connection !== null && TwilioNumbers::caller($connection) !== null;
    }

    public function call(OutgoingCall $call): string
    {
        $connection = $this->connections->for(TwilioApi::KEY);
        $caller = $connection === null ? null : TwilioNumbers::caller($connection);
        $resultUrl = $this->api->reportUrl(['report' => TwilioWebhookHandler::CALL_RESULT, 'reference' => $call->id]);
        $endUrl = $this->api->reportUrl(['report' => TwilioWebhookHandler::CALL_END, 'reference' => $call->id]);

        if ($connection === null || $caller === null) {
            throw new CallNotStarted(__('No phone service is connected.'));
        }

        if ($resultUrl === null || $endUrl === null) {
            throw new CallNotStarted(__('Calls work only on an install that Twilio can reach over https.'));
        }

        try {
            return $this->api->create($connection, 'Calls', [
                'To' => $call->userPhone,
                'From' => $caller,
                'Timeout' => self::USER_RINGS,
                'Twiml' => Twiml::connect([$call->customerPhone], $resultUrl, self::CUSTOMER_RINGS, $caller),
                'StatusCallback' => $endUrl,
            ], userIsWaiting: true);
        } catch (IntegrationRequestFailed $exception) {
            throw new CallNotStarted(TwilioErrors::reason($exception->errorCode) ?? $exception->getMessage());
        }
    }
}
