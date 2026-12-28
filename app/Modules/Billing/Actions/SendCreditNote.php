<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Data\SentCreditNote;
use App\Modules\Billing\Documents\CreditNoteDocument;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Data\MessageAttachment;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Platform\Actions\IssuePublicLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Emails a credit note to the customer with its PDF and the link of the
 * invoice (DES-0023), for the first time or once more. The caller authorises
 * `send` on the credit note.
 */
class SendCreditNote
{
    public const string TEMPLATE = 'credit_note_sent';

    public const int NOTE_MAX = SendInvoice::NOTE_MAX;

    public function __construct(
        private readonly StoreCreditNotePdf $storeCreditNotePdf,
        private readonly IssuePublicLink $issuePublicLink,
        private readonly SendCustomerMessage $sendCustomerMessage,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @param  string|null  $message  What the sender writes above the text of the email
     *
     * @throws ValidationException keyed `credit_note` or `message`
     */
    public function handle(?User $actor, CreditNote $creditNote, ?string $message = null): SentCreditNote
    {
        $note = trim((string) $message);
        Validator::make(['message' => $note], ['message' => ['nullable', 'string', 'max:'.self::NOTE_MAX]])->validate();

        $this->ensureCanBeSent($creditNote->refresh());
        $path = $this->pdf($creditNote);

        return DB::transaction(function () use ($actor, $creditNote, $note, $path): SentCreditNote {
            $invoice = Invoice::query()->with('deal')->lockForUpdate()->findOrFail($creditNote->invoice_id);
            $creditNote = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
            $this->ensureCanBeSent($creditNote);
            $this->issuePublicLink->handle($invoice, Invoice::LINK_PURPOSE);

            $email = $this->sendCustomerMessage->handle(new OutgoingMessage(
                template: self::TEMPLATE,
                subject: $creditNote,
                contact: $creditNote->contact,
                context: $invoice->deal,
                attachments: [new MessageAttachment($path, CreditNoteDocument::fileName($creditNote))],
                sender: $actor,
                note: $note === '' ? null : $note,
            ));

            if ($creditNote->sent_at === null && $email->status !== MessageStatus::Skipped) {
                $creditNote->update(['sent_at' => now()]);
                $this->timeline->creditNoteSent($invoice, $creditNote, $actor);
            }

            return new SentCreditNote($creditNote, $email);
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanBeSent(CreditNote $creditNote): void
    {
        if ($creditNote->status !== CreditNoteStatus::Issued) {
            throw ValidationException::withMessages(['credit_note' => __('A void credit note cannot be sent.')]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function pdf(CreditNote $creditNote): string
    {
        try {
            return $this->storeCreditNotePdf->handle($creditNote);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['credit_note' => __('The PDF could not be made, so the credit note was not sent. Try again. If it keeps failing, tell your administrator.')]);
        }
    }
}
