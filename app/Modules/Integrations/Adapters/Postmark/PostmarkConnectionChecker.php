<?php

namespace App\Modules\Integrations\Adapters\Postmark;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Whether Postmark accepts the token and has both streams (DES-0004
 * "Health"). Whether the sender address is confirmed, only an email shows:
 * the token of a server may not ask.
 */
class PostmarkConnectionChecker implements ConnectionChecker
{
    private const int PASSWORD_MIN = 20;

    public function __construct(private readonly PostmarkApi $api) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        if (filter_var($connection->setting('from_address'), FILTER_VALIDATE_EMAIL) === false) {
            return ConnectionCheckResult::failed(__('The sender address is not an email address.'));
        }

        if (mb_strlen((string) $connection->secrets()->get('webhook_password')) < self::PASSWORD_MIN) {
            return ConnectionCheckResult::failed(__('The webhook password needs at least :count characters.', ['count' => self::PASSWORD_MIN]));
        }

        try {
            $streams = $this->api->get($connection, '/message-streams')->json('MessageStreams');
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed(PostmarkErrors::reason($exception->isUnauthorized() ? '10' : $exception->errorCode) ?? $exception->getMessage());
        }

        foreach ([PostmarkApi::ORDER_STREAM => 'Transactional', PostmarkApi::marketingStream($connection) => 'Broadcasts'] as $id => $type) {
            if (! array_any(is_array($streams) ? $streams : [], fn (mixed $stream): bool => is_array($stream) && ($stream['ID'] ?? null) === $id && ($stream['MessageStreamType'] ?? null) === $type)) {
                return ConnectionCheckResult::failed($type === 'Broadcasts'
                    ? __('The server in Postmark has no broadcast stream with the ID ":id".', ['id' => $id])
                    : __('The server in Postmark has no transactional stream with the ID ":id".', ['id' => $id]));
            }
        }

        return ConnectionCheckResult::passed();
    }
}
