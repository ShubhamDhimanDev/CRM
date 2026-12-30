<?php

namespace App\Modules\Integrations\Adapters\Twilio;

use App\Modules\Communications\Contracts\MessageChannel;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Data\TextMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Queries\ActiveConnection;

/**
 * Sends SMS with Twilio (DES-0034, #32, #56).
 */
class TwilioSms implements MessageChannel
{
    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly TwilioApi $api,
    ) {}

    public function key(): string
    {
        return TwilioApi::KEY;
    }

    public function channel(): ChannelType
    {
        return ChannelType::Sms;
    }

    public function isAvailable(): bool
    {
        return $this->sender() !== null;
    }

    public function acceptsReplies(): bool
    {
        return TwilioNumbers::number($this->sender()) !== null;
    }

    public function send(TextMessage $message): ?string
    {
        $connection = $this->connections->for(TwilioApi::KEY);
        $sender = $connection === null ? null : TwilioNumbers::smsSender($connection);

        if ($connection === null || $sender === null) {
            throw new MessageNotDelivered(__('No SMS service is connected any more.'), isFinal: true);
        }

        $reportUrl = $message->tracksDelivery ? $this->api->reportUrl(['report' => TwilioWebhookHandler::MESSAGE_REPORT, 'reference' => $message->reference]) : null;

        try {
            return $this->api->create($connection, 'Messages', [
                'To' => $message->to,
                'From' => $sender,
                'Body' => $message->text,
                ...($reportUrl === null ? [] : ['StatusCallback' => $reportUrl]),
            ]);
        } catch (IntegrationRequestFailed $exception) {
            throw new MessageNotDelivered(
                TwilioErrors::reason($exception->errorCode) ?? $exception->getMessage(),
                isFinal: ! $exception->isOutage() && ! $exception->isUnauthorized(),
            );
        }
    }

    private function sender(): ?string
    {
        $connection = $this->connections->for(TwilioApi::KEY);

        return $connection === null ? null : TwilioNumbers::smsSender($connection);
    }
}
