<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Data\InvoiceContent;
use App\Modules\Catalogue\Contracts\Concerns\ReadsDocumentLines;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the shape of what the invoice form sends, for saving and for the
 * preview. `PriceInvoice` and `SaveInvoiceDraft` check the values. The
 * controller authorises.
 */
class InvoiceRequest extends FormRequest
{
    use ReadsDocumentLines;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string'],
            ...$this->documentLineRules(),
        ];
    }

    public function content(): InvoiceContent
    {
        /** @var array<string, mixed> $document */
        $document = $this->validated();

        return new InvoiceContent(
            lines: $this->documentLines(),
            discount: $this->discount($document),
            notes: $this->text($document, 'notes'),
        );
    }
}
