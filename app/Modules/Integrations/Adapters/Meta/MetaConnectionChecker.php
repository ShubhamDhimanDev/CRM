<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderApp;

/**
 * Whether leads can still arrive (DES-0004 "Health"): the page's token works
 * and may read leads, and the page still sends them to the app.
 */
class MetaConnectionChecker implements ConnectionChecker
{
    public function __construct(
        private readonly MetaGraph $graph,
        private readonly ProviderApp $apps,
    ) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        $app = $this->apps->for(MetaGraph::KEY);
        $token = $connection->secrets()->get('page_token');
        $pageId = $connection->external_account_id;

        if ($app === null) {
            return ConnectionCheckResult::failed(__('The details of the Meta app are missing.'));
        }

        if ($token === null || $pageId === null) {
            return ConnectionCheckResult::failed(__('No page is connected. Connect Meta again.'), revoked: true);
        }

        try {
            $known = $this->graph->inspect($app, $token, $connection);

            if (! $known->isValid) {
                return ConnectionCheckResult::failed(__('Meta no longer accepts the sign-in. Connect Meta again.'), revoked: true);
            }

            if ($known->missing(['leads_retrieval']) !== []) {
                return ConnectionCheckResult::failed(__('The permission to read leads was taken away. Connect Meta again.'));
            }

            if ($known->dataAccessEndsAt?->isPast() === true) {
                return ConnectionCheckResult::failed(__('Meta asks for a new sign-in every 90 days. Connect Meta again.'));
            }

            return in_array(MetaOAuth::LEADS, $this->graph->subscribedFields($app, $token, $pageId, $connection), true)
                ? ConnectionCheckResult::passed()
                : ConnectionCheckResult::failed(__('The page no longer sends its leads to the CRM. Connect Meta again.'));
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed($exception->getMessage());
        }
    }
}
