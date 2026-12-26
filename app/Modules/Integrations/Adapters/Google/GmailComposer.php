<?php

namespace App\Modules\Integrations\Adapters\Google;

use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Data\MessageAttachment;
use App\Modules\Communications\Data\OutgoingEmail;
use App\Modules\Platform\Actions\StoreDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * An email in the form Gmail takes it: the message itself (RFC 5322) with the
 * conversation it belongs to.
 */
class GmailComposer
{
    /**
     * Says which email of the CRM it is, so it is recognised in the mailbox.
     */
    public const string REFERENCE_HEADER = 'X-CRM-Email-Id';

    /**
     * @return array{string, string} The body of the request and its boundary
     */
    public function upload(OutgoingEmail $email): array
    {
        $boundary = Str::random(40);
        $metadata = json_encode((object) array_filter(['threadId' => $email->threadId]), JSON_THROW_ON_ERROR);

        $body = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            ."{$metadata}\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: message/rfc822\r\n\r\n"
            .$this->message($email)."\r\n"
            ."--{$boundary}--";

        return [$body, $boundary];
    }

    private function message(OutgoingEmail $email): string
    {
        $message = (new Email)
            ->from($this->address($email->from))
            ->to(...array_map($this->address(...), $email->to))
            ->cc(...array_map($this->address(...), $email->cc))
            ->subject($email->subject)
            ->text($email->text)
            ->html($email->html);
        $headers = $message->getHeaders();
        $headers->addTextHeader(self::REFERENCE_HEADER, $email->reference);

        // As text: an id of another mail program need not be a valid one.
        if ($email->inReplyTo !== null) {
            $headers->addTextHeader('In-Reply-To', $email->inReplyTo);
        }

        if ($email->references !== []) {
            $headers->addTextHeader('References', implode(' ', $email->references));
        }

        foreach ($email->attachments as $file) {
            $this->attach($message, $file);
        }

        return $message->toString();
    }

    private function attach(Email $message, MessageAttachment $file): void
    {
        $disk = Storage::disk(StoreDocument::DISK);
        $type = $disk->mimeType($file->path);

        $message->attach((string) $disk->get($file->path), $file->name, is_string($type) ? $type : 'application/octet-stream');
    }

    private function address(EmailAddress $address): Address
    {
        return new Address($address->address, $address->name ?? '');
    }
}
