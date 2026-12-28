<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Actions\IssueCreditNote;
use App\Modules\Billing\Data\CreditNoteContent;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the shape of what the credit note form sends. `PriceCreditNote`
 * checks the amounts against the invoice. The controller authorises.
 */
class CreditNoteRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:'.IssueCreditNote::REASON_MAX],
            ...self::amountRules(),
        ];
    }

    /**
     * What is credited with tax, by the id of the invoice line.
     *
     * @return array<string, list<string>>
     */
    public static function amountRules(): array
    {
        return [
            'amounts' => ['required', 'array', 'max:500'],
            'amounts.*' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function content(): CreditNoteContent
    {
        return new CreditNoteContent($this->string('reason')->toString(), self::amounts($this->validated('amounts')));
    }

    /**
     * @return array<int, string>
     */
    public static function amounts(mixed $values): array
    {
        $amounts = [];

        foreach (is_array($values) ? $values : [] as $line => $amount) {
            // Zero is no line, so a wrong key is refused as one that is not on the invoice.
            $amounts[is_int($line) ? $line : 0] = is_string($amount) ? $amount : '';
        }

        return $amounts;
    }
}
