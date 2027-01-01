<?php

namespace App\Modules\Communications\Mail;

use App\Modules\Communications\Data\MessageNotDelivered;
use App\Modules\Communications\Queries\EmailServices;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * The mailer that hands emails to the connected email service (DES-0039). What
 * the service has to know besides the email, `CustomerEmail` puts in metadata.
 */
class EmailServiceTransport extends AbstractTransport
{
    /**
     * The name of the mailer and of its transport.
     */
    public const string MAILER = 'email_service';

    public const string REFERENCE = 'reference';

    public const string MARKETING = 'marketing';

    public function __construct(private readonly EmailServices $services)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return self::MAILER.'://';
    }

    protected function doSend(SentMessage $message): void
    {
        $service = $this->services->active() ?? throw new MessageNotDelivered(__('The email service is no longer connected.'));
        $original = $message->getOriginalMessage();

        if (! $original instanceof Message) {
            throw new MessageNotDelivered(__('The email could not be sent.'), isFinal: true);
        }

        $email = MessageConverter::toEmail($original);
        $metadata = [];

        foreach ($email->getHeaders()->all() as $header) {
            if ($header instanceof MetadataHeader) {
                $metadata[$header->getKey()] = $header->getValue();
            }
        }

        $id = $service->send($email, $metadata[self::REFERENCE] ?? null, isset($metadata[self::MARKETING]));

        if ($id !== null) {
            $message->setMessageId($id);
        }
    }
}
