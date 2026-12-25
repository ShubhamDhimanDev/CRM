<?php

namespace App\Modules\Quotes\Http\Requests;

use App\Modules\Platform\Data\OpenedPublicLink;
use App\Modules\Quotes\Actions\AcceptQuote;
use App\Modules\Quotes\Data\QuoteAcceptance;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The customer's name and the ticked confirmation. The link in the address
 * authorises.
 */
class AcceptQuoteRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.AcceptQuote::NAME_MAX],
            'confirmed' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => __('Enter your name.'),
            'confirmed.accepted' => __('Confirm that you accept the quote.'),
        ];
    }

    /**
     * Back to the page of the link. The page names no referrer, and the last
     * address of the session could be the PDF.
     */
    protected function getRedirectUrl(): string
    {
        return OpenedPublicLink::of($this)->link->url();
    }

    public function acceptance(): QuoteAcceptance
    {
        return new QuoteAcceptance($this->string('name')->toString(), $this->ip(), $this->userAgent());
    }
}
