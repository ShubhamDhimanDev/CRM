<?php

namespace App\Modules\Payments\Http\Requests;

use App\Modules\Platform\Data\OpenedPublicLink;
use Illuminate\Foundation\Http\FormRequest;

/**
 * How much the customer pays and where. The link in the address authorises;
 * `StartCheckout` checks the amount.
 */
class StartPaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'gateway' => ['required', 'string', 'max:50'],
            'amount' => ['required', 'string', 'max:25'],
        ];
    }

    /**
     * Back to the page of the link, which names no referrer.
     */
    protected function getRedirectUrl(): string
    {
        return OpenedPublicLink::of($this)->link->url();
    }
}
