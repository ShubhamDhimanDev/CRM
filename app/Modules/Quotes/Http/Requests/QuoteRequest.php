<?php

namespace App\Modules\Quotes\Http\Requests;

use App\Modules\Catalogue\Contracts\Concerns\ReadsDocumentLines;
use App\Modules\Quotes\Data\QuoteContent;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the shape of what the quote builder sends, for saving and for
 * the preview. `PriceQuote` and `SaveQuote` check the values. The controller
 * authorises.
 */
class QuoteRequest extends FormRequest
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
            'title' => ['nullable', 'string'],
            'intro' => ['nullable', 'string'],
            'terms' => ['nullable', 'string'],
            'applies_promotions' => ['sometimes', 'boolean'],
            ...$this->documentLineRules(),
        ];
    }

    public function content(): QuoteContent
    {
        /** @var array<string, mixed> $document */
        $document = $this->validated();

        return new QuoteContent(
            lines: $this->documentLines(),
            discount: $this->discount($document),
            title: $this->text($document, 'title'),
            intro: $this->text($document, 'intro'),
            terms: $this->text($document, 'terms'),
            appliesPromotions: array_key_exists('applies_promotions', $document) ? $this->boolean('applies_promotions') : null,
        );
    }
}
