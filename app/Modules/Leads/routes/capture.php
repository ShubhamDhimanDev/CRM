<?php

/*
|--------------------------------------------------------------------------
| Form capture routes
|--------------------------------------------------------------------------
|
| Loaded by LeadsServiceProvider without the "web" middleware group:
| websites have no session or CSRF token here. The form key, the website
| check, the honeypot, the captcha and the rate limits protect the address
| (DES-0007 "Lead capture").
|
*/

use App\Modules\Leads\Http\Controllers\FormCaptureController;
use Illuminate\Support\Facades\Route;

Route::post('capture/{publicKey}', [FormCaptureController::class, 'store'])
    ->where('publicKey', '[A-Za-z0-9]{1,64}')
    ->middleware('throttle:leads-capture')
    ->name('leads.capture.store');

// What a visitor typed in a form they have not sent, with their consent.
Route::post('capture/{publicKey}/unfinished', [FormCaptureController::class, 'unfinished'])
    ->where('publicKey', '[A-Za-z0-9]{1,64}')
    ->middleware('throttle:leads-capture')
    ->name('leads.capture.unfinished');

Route::options('capture/{publicKey}', [FormCaptureController::class, 'preflight'])
    ->where('publicKey', '[A-Za-z0-9]{1,64}')
    ->middleware('throttle:60,1,leads-preflight')
    ->name('leads.capture.preflight');

// What the product finder above a form finds (DES-0032).
Route::get('capture/{publicKey}/products', [FormCaptureController::class, 'products'])
    ->where('publicKey', '[A-Za-z0-9]{1,64}')
    ->middleware('throttle:120,1,leads-products')
    ->name('leads.capture.products');

Route::get('capture/{publicKey}/embed.js', [FormCaptureController::class, 'embed'])
    ->where('publicKey', '[A-Za-z0-9]{1,64}')
    ->middleware('throttle:120,1,leads-embed')
    ->name('leads.capture.embed');
