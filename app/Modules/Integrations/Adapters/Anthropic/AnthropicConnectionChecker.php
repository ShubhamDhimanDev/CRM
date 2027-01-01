<?php

namespace App\Modules\Integrations\Adapters\Anthropic;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Whether Anthropic accepts the key and lets it use the model (DES-0004
 * "Health"). Whether there is credit, the first summary shows.
 */
class AnthropicConnectionChecker implements ConnectionChecker
{
    public function __construct(private readonly AnthropicApi $api) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        try {
            $this->api->checkModel($connection);

            return ConnectionCheckResult::passed();
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed(match ($exception->status) {
                401 => __('The API key was not accepted.'),
                403, 404 => __('This account cannot use the model the CRM needs (:model).', ['model' => AnthropicApi::MODEL]),
                default => $exception->getMessage(),
            });
        }
    }
}
