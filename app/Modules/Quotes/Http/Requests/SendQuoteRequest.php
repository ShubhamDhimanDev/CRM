<?php

namespace App\Modules\Quotes\Http\Requests;

use App\Modules\Quotes\Actions\EmailQuote;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The optional message of the send dialog. The controller authorises.
 */
class SendQuoteRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['message' => ['nullable', 'string', 'max:'.EmailQuote::NOTE_MAX]];
    }

    public function message(): ?string
    {
        return $this->filled('message') ? $this->string('message')->toString() : null;
    }
}
