<?php

namespace App\Modules\Integrations\Adapters\Postmark;

use App\Modules\Communications\Contracts\EmailService;
use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Queries\ActiveConnection;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Sends the emails to customers with Postmark (DES-0039, #55).
 */
class PostmarkEmails implements EmailService
{
    /**
     * The metadata that comes back in every report.
     */
    public const string REFERENCE = 'reference';

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly PostmarkApi $api,
    ) {}

    public function key(): string
    {
        return PostmarkApi::KEY;
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(PostmarkApi::KEY);
    }

    /**
     * The headers of the email are left out: Postmark writes those for
     * unsubscribing itself in a broadcast stream, and allows no others.
     */
    public function send(Email $email, ?string $reference, bool $isMarketing): ?string
    {
        $connection = $this->connections->for(PostmarkApi::KEY) ?? throw self::notConnected();
        $name = ($email->getFrom()[0] ?? null)?->getName() ?? '';

        try {
            $id = $this->api->post($connection, '/email', array_filter([
                'From' => (new Address((string) $connection->setting('from_address'), $name))->toString(),
                'To' => $this->addresses($email->getTo()),
                'ReplyTo' => $this->addresses($email->getReplyTo()),
                'Subject' => $email->getSubject(),
                'HtmlBody' => $this->text($email->getHtmlBody()),
                'TextBody' => $this->text($email->getTextBody()),
                'Attachments' => array_map(fn (DataPart $file): array => [
                    'Name' => $file->getFilename() ?? 'file',
                    'Content' => base64_encode($file->getBody()),
                    'ContentType' => $file->getContentType(),
                ], $email->getAttachments()),
                'Metadata' => $reference === null ? null : [self::REFERENCE => $reference],
                'MessageStream' => $isMarketing ? PostmarkApi::marketingStream($connection) : PostmarkApi::ORDER_STREAM,
            ], fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []) + ['TrackOpens' => false, 'TrackLinks' => 'None'])->json('MessageID');
        } catch (IntegrationRequestFailed $exception) {
            throw new MessageNotDelivered(
                PostmarkErrors::reason($exception->errorCode) ?? $exception->getMessage(),
                isFinal: ! $exception->isOutage() && ! $exception->isUnauthorized(),
            );
        }

        return is_string($id) ? $id : null;
    }

    public function allowAgain(string $address): void
    {
        $connection = $this->connections->for(PostmarkApi::KEY) ?? throw self::notConnected();

        foreach ([PostmarkApi::ORDER_STREAM, PostmarkApi::marketingStream($connection)] as $stream) {
            try {
                $status = $this->api->post($connection, '/message-streams/'.rawurlencode($stream).'/suppressions/delete', ['Suppressions' => [['EmailAddress' => $address]]], userIsWaiting: true)->json('Suppressions.0.Status');
            } catch (IntegrationRequestFailed $exception) {
                throw new MessageNotDelivered(PostmarkErrors::reason($exception->errorCode) ?? $exception->getMessage());
            }

            // An unsubscribe or a spam complaint may keep the broadcast stream closed.
            if ($status !== 'Deleted' && $stream === PostmarkApi::ORDER_STREAM) {
                throw new MessageNotDelivered(__('Postmark keeps this address blocked. Look it up under Suppressions in Postmark.'));
            }
        }
    }

    /**
     * @param  array<Address>  $addresses
     */
    private function addresses(array $addresses): string
    {
        return implode(',', array_map(fn (Address $address): string => $address->toString(), $addresses));
    }

    /**
     * @param  resource|string|null  $body
     */
    private function text(mixed $body): ?string
    {
        return is_string($body) || $body === null ? $body : (string) stream_get_contents($body);
    }

    private static function notConnected(): MessageNotDelivered
    {
        return new MessageNotDelivered(__('The email service is no longer connected.'));
    }
}
