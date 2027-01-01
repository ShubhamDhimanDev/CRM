<?php

namespace App\Modules\Billing\Queries;

use App\Models\User;
use App\Modules\Billing\Actions\SendCreditNote;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Queries\LastMessageAbout;

/**
 * The credit notes on the page of their invoice (DES-0023), also the void
 * ones, with what the user may do. The caller authorises viewing the invoice.
 */
class CreditNotesOfInvoice
{
    public function __construct(private readonly LastMessageAbout $lastMessageAbout) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function of(Invoice $invoice, User $user): array
    {
        if ($invoice->number === null) {
            return [];
        }

        return array_values($invoice->creditNotes()->with(['issuer:id,name', 'voider:id,name'])->get()
            ->map(function (CreditNote $creditNote) use ($user): array {
                $isIssued = $creditNote->status === CreditNoteStatus::Issued;
                $message = $this->lastMessageAbout->find($creditNote, SendCreditNote::TEMPLATE);

                return [
                    'id' => $creditNote->id,
                    'number' => $creditNote->number,
                    'isVoid' => ! $isIssued,
                    'reason' => $creditNote->reason,
                    'issueDate' => $creditNote->issue_date,
                    'issuedBy' => $creditNote->issuer?->name,
                    'taxTotal' => $creditNote->tax_total->storageValue(),
                    'total' => $creditNote->total->storageValue(),
                    'voidedAt' => $creditNote->voided_at?->toIso8601String(),
                    'voidedBy' => $creditNote->voider?->name,
                    'voidReason' => $creditNote->void_reason,
                    'email' => $message === null ? null : [
                        'status' => $message->status->value,
                        'address' => $message->to_address,
                        'error' => $message->error,
                        'deliveredAt' => $message->delivered_at?->toIso8601String(),
                        'createdAt' => $message->created_at?->toIso8601String(),
                    ],
                    'can' => [
                        'send' => $isIssued && $user->can('send', $creditNote),
                        'void' => $isIssued && $user->can('void', $creditNote),
                    ],
                ];
            })
            ->all());
    }
}
