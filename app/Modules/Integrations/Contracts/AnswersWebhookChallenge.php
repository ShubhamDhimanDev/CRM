<?php

namespace App\Modules\Integrations\Contracts;

use Illuminate\Http\Request;

/**
 * For the webhook handler of a provider that first asks, with a GET, whether
 * the address belongs to the client (DES-0004 "Inbound webhook pipeline").
 */
interface AnswersWebhookChallenge
{
    /**
     * The text to answer with, or null when the request does not prove that
     * the provider's app is the client's.
     */
    public function challenge(Request $request): ?string;
}
