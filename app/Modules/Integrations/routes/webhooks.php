<?php

/*
|--------------------------------------------------------------------------
| Webhook routes
|--------------------------------------------------------------------------
|
| Loaded by IntegrationsServiceProvider without the "web" middleware group:
| providers have no session or CSRF token, and every call is verified by its
| signature (DES-0004 "Inbound webhook pipeline"). Deliberately without the
| module switch; see WebhookController.
|
*/

use App\Modules\Integrations\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/{provider}', [WebhookController::class, 'store'])
    ->where('provider', '[a-z][a-z0-9_]{0,49}')
    ->middleware('throttle:webhooks')
    ->name('integrations.webhooks.store');

Route::get('webhooks/{provider}', [WebhookController::class, 'challenge'])
    ->where('provider', '[a-z][a-z0-9_]{0,49}')
    ->middleware('throttle:webhooks')
    ->name('integrations.webhooks.challenge');
