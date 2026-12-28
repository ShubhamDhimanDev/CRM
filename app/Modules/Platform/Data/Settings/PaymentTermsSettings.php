<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `platform.payment_terms`: due days, terms and bank details printed on
 * invoices (DES-0002 amendment 2026-12-14, P1, P5).
 *
 * Bank details are a labelled list, so names such as BSB, IBAN or sort code
 * stay out of the core (ADR-0006). Labels are distinct, ignoring case, so
 * printed details are unambiguous (REV-0005 finding 2). They are not secrets: they print on every
 * invoice, so they are stored unencrypted and audited in full (P5). Their
 * integrity is protected by their own permission, password confirmation
 * and an email to every active Owner when they change (P8, P10).
 *
 * @phpstan-type BankDetail array{label: string, value: string}
 */
final class PaymentTermsSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int DUE_DAYS_MAX = 365;

    public const int TERMS_TEXT_MAX = 2000;

    public const int BANK_DETAILS_MAX = 8;

    public const int BANK_LABEL_MAX = 50;

    public const int BANK_VALUE_MAX = 100;

    /**
     * Fits `invoices.title` and `credit_notes.title`, string(100) (DES-0011,
     * DES-0023).
     */
    public const int DOCUMENT_TITLE_MAX = 100;

    public const int INVOICE_FOOTER_MAX = 1000;

    /**
     * @param  int  $due_days  0 = due on receipt
     * @param  list<BankDetail>  $bank_details  In print order
     */
    public function __construct(
        public readonly int $due_days,
        public readonly ?string $terms_text,
        public readonly array $bank_details,
        public readonly string $document_title,
        public readonly string $credit_note_title,
        public readonly ?string $invoice_footer,
    ) {}

    public static function group(): string
    {
        return 'platform.payment_terms';
    }

    public static function defaults(): array
    {
        return [
            'due_days' => 14,
            'terms_text' => null,
            'bank_details' => [],
            'document_title' => 'Invoice',
            'credit_note_title' => 'Credit note',
            'invoice_footer' => null,
        ];
    }

    public static function rules(): array
    {
        return [
            'due_days' => ['required', 'integer', 'between:0,'.self::DUE_DAYS_MAX],
            'terms_text' => ['nullable', 'string', 'max:'.self::TERMS_TEXT_MAX],
            'bank_details' => ['present', 'array', 'list', 'max:'.self::BANK_DETAILS_MAX],
            'bank_details.*' => ['array:label,value'],
            'bank_details.*.label' => ['required', 'string', 'max:'.self::BANK_LABEL_MAX, 'distinct:ignore_case'],
            'bank_details.*.value' => ['required', 'string', 'max:'.self::BANK_VALUE_MAX],
            'document_title' => ['required', 'string', 'max:'.self::DOCUMENT_TITLE_MAX],
            'credit_note_title' => ['required', 'string', 'max:'.self::DOCUMENT_TITLE_MAX],
            'invoice_footer' => ['nullable', 'string', 'max:'.self::INVOICE_FOOTER_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $bankDetails = [];

        foreach (self::arrayValue($values['bank_details']) as $detail) {
            if (is_array($detail) && is_string($detail['label'] ?? null) && is_string($detail['value'] ?? null)) {
                $bankDetails[] = ['label' => $detail['label'], 'value' => $detail['value']];
            }
        }

        $dueDays = self::intValue($values['due_days'], 14);

        return new self(
            due_days: $dueDays >= 0 && $dueDays <= self::DUE_DAYS_MAX ? $dueDays : 14,
            terms_text: self::nullableString($values['terms_text']),
            bank_details: $bankDetails,
            document_title: self::stringValue($values['document_title'], 'Invoice'),
            credit_note_title: self::stringValue($values['credit_note_title'], 'Credit note'),
            invoice_footer: self::nullableString($values['invoice_footer']),
        );
    }

    public function toArray(): array
    {
        return [
            'due_days' => $this->due_days,
            'terms_text' => $this->terms_text,
            'bank_details' => $this->bank_details,
            'document_title' => $this->document_title,
            'credit_note_title' => $this->credit_note_title,
            'invoice_footer' => $this->invoice_footer,
        ];
    }
}
