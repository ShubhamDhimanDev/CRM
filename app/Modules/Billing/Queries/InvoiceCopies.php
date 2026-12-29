<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Contacts\Queries\CompanyAssets;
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
 * customer with the deal's fields that documents show, and the dates. A
 * contact of a company gets it in the name of the company, with the company's
 * payment terms (DES-0026).
 */
class InvoiceCopies
{
    /**
     * The columns of the contact an invoice keeps.
     */
    private const array CUSTOMER_KEYS = ['display_name', 'email', 'phone', ...self::ADDRESS_KEYS];

    private const array ADDRESS_KEYS = ['address_line1', 'address_line2', 'locality', 'region', 'postcode', 'country_code'];

    public function __construct(
        private readonly Settings $settings,
        private readonly CustomFields $customFields,
        private readonly CompanyAssets $companyAssets,
    ) {}

    /**
     * @return array{company_id: int|null, title: string, issue_date: string, due_date: string, seller: array<string, mixed>, customer: array<string, mixed>}
     */
    public function of(Invoice $invoice): array
    {
        $payment = $this->settings->get(PaymentTermsSettings::class);
        $today = CarbonImmutable::now($this->settings->get(RegionalSettings::class)->timezone);

        $company = Company::ofContact($invoice->contact_id);
        $assets = $this->companyAssets->documentDetail($invoice->deal->assets()->with(['customFieldValues', 'customFieldMultiValues'])->get());

        return [
            'company_id' => $company?->id,
            'title' => $payment->document_title,
            'issue_date' => $today->toDateString(),
            'due_date' => $today->addDays($company->payment_due_days ?? $payment->due_days)->toDateString(),
            'seller' => [
                ...$this->seller(),
                'terms_text' => $this->terms($payment, $company),
                'bank_details' => $payment->bank_details,
                'invoice_footer' => $payment->invoice_footer,
            ],
            'customer' => [
                ...$this->customer($invoice->contact, $company),
                'details' => [
                    ...($company?->business_number === null ? [] : [['label' => __('Business number'), 'value' => $company->business_number]]),
                    ...($assets === null ? [] : [$assets]),
                    ...array_map(
                        fn (array $field): array => ['label' => $field['label'], 'value' => $field['value']],
                        $this->customFields->documentValues($invoice->deal),
                    ),
                ],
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
     * The company with the contact as the person it is for. What the company
     * lacks, the contact gives; an address is taken as a whole.
     *
     * @return array<string, mixed>
     */
    private function customer(Contact $contact, ?Company $company): array
    {
        $person = $contact->only(self::CUSTOMER_KEYS);

        if ($company === null) {
            return $person;
        }

        $address = $company->only(self::ADDRESS_KEYS);
        $hasAddress = array_filter(array_diff_key($address, ['country_code' => true]), fn (mixed $part): bool => $part !== null) !== [];

        return [
            ...$person,
            ...($hasAddress ? $address : []),
            'display_name' => $company->name,
            'attention' => $contact->display_name,
            'email' => $company->email ?? $contact->email,
            'phone' => $company->phone ?? $contact->phone,
        ];
    }

    /**
     * Terms of the company's own go above the general text.
     */
    private function terms(PaymentTermsSettings $payment, ?Company $company): ?string
    {
        $days = $company?->payment_due_days;

        if ($days === null || $days === $payment->due_days) {
            return $payment->terms_text;
        }

        $own = $days === 0
            ? __('Your payment terms: due on receipt.')
            : trans_choice('Your payment terms: :count day from the invoice date.|Your payment terms: :count days from the invoice date.', $days, ['count' => $days]);

        return $payment->terms_text === null ? $own : $own."\n\n".$payment->terms_text;
    }

    /**
     * @return array<string, mixed>
     */
    private function seller(): array
    {
        return DocumentSeller::fromSettings($this->settings->get(BusinessSettings::class), $this->settings->get(BrandSettings::class))->toArray();
    }
}
