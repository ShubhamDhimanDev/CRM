<?php

namespace App\Modules\Integrations\Adapters\Twilio;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Whether the values look right and Twilio accepts the keys (DES-0004
 * "Health"). Whether the number belongs to the account, the first SMS or call
 * shows.
 */
class TwilioConnectionChecker implements ConnectionChecker
{
    public function __construct(private readonly TwilioApi $api) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        if (preg_match('/^AC[0-9a-f]{32}$/D', (string) ($connection->settings['account_sid'] ?? '')) !== 1) {
            return ConnectionCheckResult::failed(__('This is not an Account SID. It starts with AC and has 34 characters.'));
        }

        $sender = TwilioNumbers::smsSender($connection);

        if ($sender !== null && ! TwilioNumbers::isValidSender($sender)) {
            return ConnectionCheckResult::failed(__('The SMS sender has to be a number such as +61400000000, or a name of up to 11 letters and digits.'));
        }

        if (($connection->settings['phone_number'] ?? '') !== '' && TwilioNumbers::caller($connection) === null) {
            return ConnectionCheckResult::failed(__('The number for calls has to start with + and the country code.'));
        }

        try {
            return $this->api->accountStatus($connection) === 'active'
                ? ConnectionCheckResult::passed()
                : ConnectionCheckResult::failed(__('The Twilio account is suspended or closed.'));
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed(match ($exception->status) {
                401, 404 => __('The Account SID and auth token were not accepted.'),
                default => $exception->getMessage(),
            });
        }
    }
}
