<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Data\SentInvoice;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceSent;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoicePdf;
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
 * Emails an issued invoice to the customer with its PDF and link (DES-0011
 * `SendInvoice`, #45). The first email that can go out makes it `sent`;
 * sending again keeps the status. When the customer cannot be reached the
 * invoice stays as it was, and the message says why. The caller authorises
 * `send` on the invoice.
 */
class SendInvoice
{
    public const string TEMPLATE = 'invoice_sent';

    public const int NOTE_MAX = 2000;

    /**
     * An invoice is sent from any of these; a paid one as proof.
     */
    public const array SENDABLE = [InvoiceStatus::Issued, InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid];

    public function __construct(
        private readonly StoreInvoicePdf $storeInvoicePdf,
        private readonly InvoicePdf $invoicePdf,
        private readonly IssuePublicLink $issuePublicLink,
        private readonly SendCustomerMessage $sendCustomerMessage,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @param  User|null  $actor  Null when the CRM sends it by itself
     * @param  string|null  $message  What the sender writes above the text of the email
     * @param  string|null  $idempotencyKey  The same key never sends a second email
     *
     * @throws ValidationException keyed `invoice` or `message`
     */
    public function handle(?User $actor, Invoice $invoice, ?string $message = null, ?string $idempotencyKey = null): SentInvoice
    {
        $note = trim((string) $message);
        Validator::make(['message' => $note], ['message' => ['nullable', 'string', 'max:'.self::NOTE_MAX]])->validate();

        $current = Invoice::query()->findOrFail($invoice->id);
        $this->ensureCanBeSent($current);
        $path = $this->pdf($current);

        return DB::transaction(function () use ($actor, $invoice, $note, $path, $idempotencyKey): SentInvoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureCanBeSent($invoice);
            $this->issuePublicLink->handle($invoice, Invoice::LINK_PURPOSE);

            $email = $this->sendCustomerMessage->handle(new OutgoingMessage(
                template: self::TEMPLATE,
                subject: $invoice,
                contact: $invoice->contact,
                context: $invoice->deal,
                attachments: [new MessageAttachment($path, $this->invoicePdf->fileName($invoice))],
                idempotencyKey: $idempotencyKey,
                sender: $actor,
                note: $note === '' ? null : $note,
            ));

            if ($invoice->sent_at === null && $email->status !== MessageStatus::Skipped) {
                $invoice->fill([
                    'status' => $invoice->status === InvoiceStatus::Issued ? InvoiceStatus::Sent : $invoice->status,
                    'sent_at' => now(),
                ])->save();

                $this->timeline->sent($invoice, $actor);

                DB::afterCommit(fn () => InvoiceSent::dispatch($invoice->id, $actor?->id));
            }

            return new SentInvoice($invoice, $email);
        });
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanBeSent(Invoice $invoice): void
    {
        if (! in_array($invoice->status, self::SENDABLE, true)) {
            throw ValidationException::withMessages(['invoice' => match ($invoice->status) {
                InvoiceStatus::Draft => __('Issue the invoice before you send it.'),
                InvoiceStatus::Credited => __('This invoice is credited in full. Send the credit note instead.'),
                default => __('A cancelled invoice cannot be sent.'),
            }]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function pdf(Invoice $invoice): string
    {
        try {
            return $this->storeInvoicePdf->handle($invoice);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['invoice' => __('The PDF could not be made, so the invoice was not sent. Try again. If it keeps failing, tell your administrator.')]);
        }
    }
}
