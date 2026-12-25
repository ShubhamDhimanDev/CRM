<?php

namespace App\Modules\Communications\Mail;

use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Platform\Actions\StoreDocument;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A stored customer message as an email. The sender name and the reply
 * address come from the email settings (`ApplyBrandConfig`).
 */
class CustomerEmail extends Mailable
{
    public function __construct(public readonly CustomerMessage $message) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->message->subject);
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
