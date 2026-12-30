<?php

namespace App\Modules\Integrations\Adapters\Twilio;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderAddresses;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Calls Twilio's REST API with the keys of a connection (DES-0034).
 */
class TwilioApi
{
    public const string KEY = 'twilio';

    public const string LABEL = 'Twilio';

    public const string BASE_URL = 'https://api.twilio.com/2010-04-01';

    public function __construct(
        private readonly CallProvider $callProvider,
        private readonly ProviderAddresses $addresses,
    ) {}

    /**
     * Creates something, for example a message. Twilio has no way to refuse
     * the same one twice.
     *
     * @param  array<string, string|int>  $values
     * @return string Its id
     *
     * @throws IntegrationRequestFailed
     */
    public function create(IntegrationConnection $connection, string $resource, array $values, bool $userIsWaiting = false): string
    {
        $response = $this->callProvider->handle(
            $connection,
            self::BASE_URL,
            fn (PendingRequest $http): Response => $this->signedIn($http, $connection)->asForm()->post($this->path($connection, "/{$resource}.json"), $values),
            $userIsWaiting,
            fn (Response $refusal): ?string => $this->errorCode($refusal),
        );
        $id = $response->json('sid');

        return is_string($id) ? $id : '';
    }

    /**
     * The account itself, which costs nothing to ask for.
     *
     * @throws IntegrationRequestFailed
     */
    public function accountStatus(IntegrationConnection $connection): ?string
    {
        $status = $this->callProvider->handle(
            $connection,
            self::BASE_URL,
            fn (PendingRequest $http): Response => $this->signedIn($http, $connection)->get($this->path($connection, '.json')),
        )->json('status');

        return is_string($status) ? $status : null;
    }

    /**
     * Where Twilio reports what became of something; null on a computer it
     * cannot reach, because it refuses such an address.
     *
     * @param  array<string, string|int>  $query
     */
    public function reportUrl(array $query): ?string
    {
        $address = $this->addresses->urlFor(self::KEY).'?'.http_build_query($query);

        return str_starts_with($address, 'https://') ? $address : null;
    }

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('account_sid', 'Account SID', help: 'On the first page of the Twilio console. It starts with AC.'),
            new ProviderField('auth_token', 'Auth token', secret: true, help: 'Next to the Account SID in the Twilio console.'),
            new ProviderField('sms_sender', 'SMS sender', required: false, help: 'A number of yours at Twilio, such as +61400000000, or a name of up to 11 letters and digits. Customers cannot reply to a name, and Australia needs it registered first. Leave empty to send no SMS.'),
            new ProviderField('phone_number', 'Number for calls', required: false, help: 'A number of yours at Twilio that can make calls, with + and the country code. Customers see it when you call them. Leave empty to make no calls.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Open a Twilio account and add a payment method. Twilio charges for the number, every SMS and every minute of a call.',
            'Buy a number for the country of the business that can do voice and SMS.',
            'In the settings of the number, under Voice, choose Webhook for "A call comes in" and enter the webhook address below. Enter the same address for "Call status changes".',
            'Under Messaging, choose Webhook for "A message comes in" and enter the same address.',
            'Allow only the countries of your customers under Geographic permissions, for SMS and for calls, so that nobody can run up a bill.',
            'After connecting, choose who answers calls under Admin, Phone calls. Everybody who calls customers from the CRM adds their own phone number to their profile.',
        ];
    }

    private function signedIn(PendingRequest $http, IntegrationConnection $connection): PendingRequest
    {
        return $http->withBasicAuth((string) ($connection->settings['account_sid'] ?? ''), (string) $connection->secrets()->get('auth_token'));
    }

    private function path(IntegrationConnection $connection, string $rest): string
    {
        return '/Accounts/'.rawurlencode((string) ($connection->settings['account_sid'] ?? '')).$rest;
    }

    private function errorCode(Response $response): ?string
    {
        $code = $response->json('code');

        return is_int($code) || is_string($code) ? (string) $code : null;
    }
}
