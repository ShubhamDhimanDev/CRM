<?php

namespace App\Modules\Integrations\Adapters\Stripe;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;
use Stripe\Checkout\Session;
use Stripe\Collection;
use Stripe\StripeClient;

/**
 * Whether the keys look right and Stripe accepts the secret one (DES-0004
 * "Health"). Whether the webhook arrives, only a payment shows.
 */
class StripeConnectionChecker implements ConnectionChecker
{
    public function __construct(private readonly StripeApi $api) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        $secrets = $connection->secrets();

        if (preg_match('/^(sk|rk)_\S+$/D', (string) $secrets->get('secret_key')) !== 1) {
            return ConnectionCheckResult::failed(__('This is not a secret key. It starts with sk_ or rk_.'));
        }

        if (! str_starts_with((string) $secrets->get('webhook_secret'), 'whsec_')) {
            return ConnectionCheckResult::failed(__('This is not the signing secret of a webhook. It starts with whsec_.'));
        }

        try {
            $this->api->call($connection, /** @return Collection<Session> */ fn (StripeClient $stripe): Collection => $stripe->checkout->sessions->all(['limit' => 1]));

            return ConnectionCheckResult::passed();
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed(match ($exception->status) {
                401 => __('The secret key was not accepted.'),
                403 => __('The key may not use Checkout Sessions. Give it write access to them in Stripe.'),
                default => $exception->getMessage(),
            });
        }
    }
}
