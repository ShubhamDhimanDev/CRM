<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\DocumentSeller;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;

/**
 * What an invoice copies when it is issued, so that later changes of the
 * settings, the contact or the deal never change it (DES-0011 "Tax invoice
 * content"): the seller with payment terms, bank details and footer, the
 * customer with the deal's fields that documents show, and the dates.
 */
class InvoiceCopies
{
    /**
     * The columns of the contact an invoice keeps.
     */
    private const array CUSTOMER_KEYS = ['display_name', 'email', 'phone', 'address_line1', 'address_line2', 'locality', 'region', 'postcode', 'country_code'];

    public function __construct(
        private readonly Settings $settings,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @return array{title: string, issue_date: string, due_date: string, seller: array<string, mixed>, customer: array<string, mixed>}
     */
    public function of(Invoice $invoice): array
    {
        $payment = $this->settings->get(PaymentTermsSettings::class);
        $today = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone);

        return [
            'title' => $payment->document_title,
            'issue_date' => $today->toDateString(),
            'due_date' => $today->addDays($payment->due_days)->toDateString(),
            'seller' => [
                ...$this->seller(),
                'terms_text' => $payment->terms_text,
                'bank_details' => $payment->bank_details,
                'invoice_footer' => $payment->invoice_footer,
            ],
            'customer' => [
                ...$invoice->contact->only(self::CUSTOMER_KEYS),
                'details' => array_map(
                    fn (array $field): array => ['label' => $field['label'], 'value' => $field['value']],
                    $this->customFields->documentValues($invoice->deal),
                ),
            ],
        ];
    }

    /**
     * What a credit note copies (DES-0023): the seller as it is now, and the
     * customer the invoice was issued to.
     *
     * @return array{title: string, issue_date: string, seller: array<string, mixed>, customer: array<string, mixed>}
     */
    public function forCreditNote(Invoice $invoice): array
    {
        return [
            'title' => $this->settings->get(PaymentTermsSettings::class)->credit_note_title,
            'issue_date' => CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone)->toDateString(),
            'seller' => $this->seller(),
            'customer' => $invoice->customer ?? $invoice->contact->only(self::CUSTOMER_KEYS),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seller(): array
    {
        return DocumentSeller::fromSettings($this->settings->get(BusinessSettings::class), $this->settings->get(BrandSettings::class))->toArray();
    }
}
