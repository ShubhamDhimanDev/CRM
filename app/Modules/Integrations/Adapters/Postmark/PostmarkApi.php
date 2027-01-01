<?php

namespace App\Modules\Integrations\Adapters\Postmark;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Calls Postmark's API with the token of one server at Postmark (DES-0039).
 */
class PostmarkApi
{
    public const string KEY = 'postmark';

    public const string LABEL = 'Postmark';

    public const string BASE_URL = 'https://api.postmarkapp.com';

    /**
     * The stream every server at Postmark has for emails about an order.
     */
    public const string ORDER_STREAM = 'outbound';

    /**
     * The one it has for emails to many, unless the client made another.
     */
    private const string BROADCAST_STREAM = 'broadcast';

    public function __construct(private readonly CallProvider $callProvider) {}

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws IntegrationRequestFailed
     */
    public function post(IntegrationConnection $connection, string $path, array $values, bool $userIsWaiting = false): Response
    {
        return $this->callProvider->handle(
            $connection,
            self::BASE_URL,
            fn (PendingRequest $http): Response => $this->signedIn($http, $connection)->post($path, $values),
            $userIsWaiting,
            $this->errorCode(...),
        );
    }

    /**
     * @throws IntegrationRequestFailed
     */
    public function get(IntegrationConnection $connection, string $path): Response
    {
        return $this->callProvider->handle(
            $connection,
            self::BASE_URL,
            fn (PendingRequest $http): Response => $this->signedIn($http, $connection)->get($path),
            errorCode: $this->errorCode(...),
        );
    }

    public static function marketingStream(IntegrationConnection $connection): string
    {
        return $connection->setting('marketing_stream') ?? self::BROADCAST_STREAM;
    }

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('server_token', 'Server API token', secret: true, help: 'In Postmark, open your server, then API Tokens.'),
            new ProviderField('from_address', 'Sender address', help: 'Customers see it as the sender. Its domain has to be confirmed in Postmark.'),
            new ProviderField('webhook_password', 'Webhook password', secret: true, help: 'Make up a long one, at least 20 characters, and enter the same in the webhooks in Postmark. It proves that a report comes from Postmark.'),
            new ProviderField('marketing_stream', 'Broadcast stream', required: false, help: 'The ID of the stream for follow-up emails and campaigns. Leave empty for the one Postmark made, "broadcast".'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Open a Postmark account and ask for its approval. Until then Postmark only sends to addresses of your own domain. It charges by the number of emails.',
            'Under Sender Signatures, add the domain of the business and enter the DNS records Postmark shows where the domain is managed.',
            'Create a server in Postmark. It has a transactional stream for quotes, invoices and bookings, and a broadcast stream for follow-up emails and campaigns.',
            'In each of the two streams, add a webhook with the webhook address below. Under basic auth enter any user name and the webhook password.',
            'Tick Delivery, Bounce, Spam complaint and Subscription change for both webhooks. Leave the message content out.',
            'From then on emails to customers go through Postmark. Emails to staff, sign-in links and invitations still use the mail server of the CRM.',
        ];
    }

    private function signedIn(PendingRequest $http, IntegrationConnection $connection): PendingRequest
    {
        return $http->withHeader('X-Postmark-Server-Token', (string) $connection->secrets()->get('server_token'));
    }

    private function errorCode(Response $response): ?string
    {
        $code = $response->json('ErrorCode');

        return is_int($code) ? (string) $code : null;
    }
}
