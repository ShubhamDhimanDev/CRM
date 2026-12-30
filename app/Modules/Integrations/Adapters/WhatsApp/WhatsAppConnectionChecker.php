<?php

namespace App\Modules\Integrations\Adapters\WhatsApp;

use App\Modules\Integrations\Adapters\Meta\MetaTokenApi;
use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Whether the number belongs to the account and the token may use both
 * (DES-0004 "Health"). Whether messages arrive, only a message shows.
 */
class WhatsAppConnectionChecker implements ConnectionChecker
{
    public function __construct(private readonly MetaTokenApi $api) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        $numberId = (string) $connection->setting('phone_number_id');
        $accountId = (string) $connection->setting('business_account_id');

        if (! ctype_digit($numberId) || ! ctype_digit($accountId)) {
            return ConnectionCheckResult::failed(__('The two IDs are numbers without spaces. The phone number itself does not go here.'));
        }

        try {
            $numbers = $this->api->get($connection, "{$accountId}/phone_numbers", ['fields' => 'id', 'limit' => '100'])->json('data');
        } catch (IntegrationRequestFailed $exception) {
            return match ($exception->errorCode) {
                '190' => ConnectionCheckResult::failed(__('Meta does not accept the access token. Make a new one for the system user.'), revoked: true),
                '10', '200' => ConnectionCheckResult::failed(__('The token may not use this WhatsApp account. It needs whatsapp_business_management and whatsapp_business_messaging.')),
                '100' => ConnectionCheckResult::failed(__('Meta does not know this account, or the app secret does not belong to the token.')),
                default => ConnectionCheckResult::failed($exception->getMessage()),
            };
        }

        return array_any(is_array($numbers) ? $numbers : [], fn (mixed $number): bool => is_array($number) && ($number['id'] ?? null) === $numberId)
            ? ConnectionCheckResult::passed()
            : ConnectionCheckResult::failed(__('The phone number ID does not belong to this WhatsApp account.'));
    }
}
