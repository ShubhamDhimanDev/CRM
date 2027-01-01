<?php

namespace App\Modules\Communications\Mail;

use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Queries\MailboxOf;
use App\Modules\Platform\Actions\StoreDocument;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * A stored customer message as an email. The sender name and the reply
 * address come from the email settings (`ApplyBrandConfig`), the reply
 * address first from the mailbox of the deal's owner.
 */
class CustomerEmail extends Mailable
{
    /**
     * @param  bool  $isForService  Whether it goes to an email service, which gets what `EmailServiceTransport` needs in metadata
     */
    public function __construct(
        public readonly CustomerMessage $message,
        private readonly bool $isForService = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message->subject, metadata: $this->isForService ? $this->serviceMetadata() : [], using: [$this->answerToOwner(...)]);
    }

    /**
     * @return array<string, string>
     */
    private function serviceMetadata(): array
    {
        return [
            ...($this->message->exists ? [EmailServiceTransport::REFERENCE => $this->message->reference()] : []),
            ...($this->message->is_marketing ? [EmailServiceTransport::MARKETING => '1'] : []),
        ];
    }

    /**
     * Answers about a deal go to the connected mailbox of its owner, so that
     * they are logged too (DES-0012 question 7); without one to the address
     * of the business.
     */
    private function answerToOwner(Email $email): void
    {
        $mailbox = app(MailboxOf::class)->ownerOf($this->message->context);

        if ($mailbox !== null) {
            $email->replyTo(new Address($mailbox->address, $mailbox->user->name));
        }
    }

    /**
     * The unsubscribe button of the mail program (RFC 8058), for a follow-up.
     */
    public function headers(): Headers
    {
        if (! $this->message->is_marketing || $this->message->link_token === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.route('communications.unsubscribe.store', ['token' => $this->message->link_token]).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.messages.customer-text', with: ['text' => $this->message->body], htmlString: $this->message->html);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return array_map(
            fn (array $file): Attachment => Attachment::fromStorageDisk(StoreDocument::DISK, $file['path'])->as($file['name']),
            $this->message->attachments ?? [],
        );
    }
}
