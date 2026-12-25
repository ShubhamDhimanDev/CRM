<?php

namespace App\Modules\Integrations\Adapters\Stripe;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Models\IntegrationConnection;
use Closure;
use Stripe\ApiRequestor;
use Stripe\Exception\ExceptionInterface;
use Stripe\Stripe;
use Stripe\StripeClient;

/**
 * Calls Stripe with the keys of a connection (#46). The version of the API is
 * the one the package is made for.
 */
class StripeApi
{
    public const string KEY = 'stripe';

    public const string LABEL = 'Stripe';

    public const string BASE_URL = 'https://api.stripe.com';

    public function __construct(private readonly CallProvider $callProvider) {}

    /**
     * @template TResult
     *
     * @param  Closure(StripeClient): TResult  $use
     * @return TResult
     *
     * @throws IntegrationRequestFailed when Stripe refuses or cannot be reached, or its answer cannot be read
     */
    public function call(IntegrationConnection $connection, Closure $use, bool $userIsWaiting = false): mixed
    {
        // The package keeps both for the whole process, so they are set for every call.
        ApiRequestor::setHttpClient(new StripeHttpClient($this->callProvider, $connection, $userIsWaiting));
        Stripe::setEnableTelemetry(false);

        try {
            return $use(new StripeClient(['api_key' => $connection->secrets()->get('secret_key'), 'max_network_retries' => 0]));
        } catch (ExceptionInterface) {
            // Its text can hold parts of the request or the answer.
            throw IntegrationRequestFailed::unreachable(self::KEY, self::LABEL);
        }
    }
}
