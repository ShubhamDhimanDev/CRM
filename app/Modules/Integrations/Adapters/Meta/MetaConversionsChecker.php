<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Whether the token belongs to the dataset (DES-0004 "Health"). Sends no
 * event.
 */
class MetaConversionsChecker implements ConnectionChecker
{
    public function __construct(private readonly MetaTokenApi $api) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        $ids = array_filter([$connection->setting('dataset_id'), $connection->setting('whatsapp_dataset_id')]);

        foreach ($ids as $id) {
            if (! ctype_digit($id)) {
                return ConnectionCheckResult::failed(__('A dataset ID is a number without spaces.'));
            }
        }

        try {
            foreach ($ids as $id) {
                $this->api->get($connection, $id, ['fields' => 'id']);
            }

            return ConnectionCheckResult::passed();
        } catch (IntegrationRequestFailed $exception) {
            return match ($exception->errorCode) {
                '190' => ConnectionCheckResult::failed(__('Meta does not accept the access token. Generate a new one in the Events Manager.'), revoked: true),
                '10', '100', '200' => ConnectionCheckResult::failed(__('The token may not use this dataset, or Meta does not know it.')),
                default => ConnectionCheckResult::failed($exception->getMessage()),
            };
        }
    }
}
