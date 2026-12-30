<?php

namespace App\Modules\Integrations\Contracts;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * For the webhook handler of a provider that reads the answer, such as a
 * phone service that asks what to do with a call (DES-0034). Any other
 * provider only needs to know that the call arrived.
 */
interface AnswersWebhook
{
    /**
     * Called after the signature was checked and the events were stored,
     * also while a module is switched off. The provider waits, so this must
     * not call other services.
     */
    public function answer(Request $request): Response;
}
