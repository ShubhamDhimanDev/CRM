<?php

namespace App\Modules\Integrations\Adapters\Messenger;

use App\Modules\Integrations\Adapters\Meta\MetaTokenApi;
use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Whether the token works for the page, and the page sends its messages to an
 * app (DES-0004 "Health"). Meta does not say which app the token belongs to.
 */
class MessengerConnectionChecker implements ConnectionChecker
{
    public function __construct(private readonly MetaTokenApi $api) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        $pageId = (string) $connection->setting('page_id');

        if (! ctype_digit($pageId)) {
            return ConnectionCheckResult::failed(__('The page ID is a number without spaces, not the name of the page.'));
        }

        try {
            $apps = $this->api->get($connection, "{$pageId}/subscribed_apps")->json('data');
        } catch (IntegrationRequestFailed $exception) {
            return match ($exception->errorCode) {
                '190' => ConnectionCheckResult::failed(__('Meta does not accept the page token. Generate a new one in the Meta app.'), revoked: true),
                '10', '200' => ConnectionCheckResult::failed(__('The token may not use this page. It needs pages_messaging and pages_manage_metadata.')),
                '100' => ConnectionCheckResult::failed(__('Meta does not know this page, or the app secret does not belong to the token.')),
                default => ConnectionCheckResult::failed($exception->getMessage()),
            };
        }

        return array_any(is_array($apps) ? $apps : [], fn (mixed $app): bool => is_array($app) && in_array('messages', (array) ($app['subscribed_fields'] ?? []), true))
            ? ConnectionCheckResult::passed()
            : ConnectionCheckResult::failed(__('The page does not send its messages yet. In the Meta app under Messenger, API settings, subscribe the page to messages.'));
    }
}
