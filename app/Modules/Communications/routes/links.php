<?php

/*
|--------------------------------------------------------------------------
| The picture in customer emails
|--------------------------------------------------------------------------
|
| Loaded by CommunicationsServiceProvider without the "web" middleware group:
| a mail program loads it (DES-0025), so it needs no session or cookie. Large
| mail services load the pictures of many customers from one address, so the
| limit is wide.
|
*/

use App\Modules\Communications\Http\Controllers\MessageLinkController;
use Illuminate\Support\Facades\Route;

Route::get('m/{token}/open', [MessageLinkController::class, 'opened'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:600,1,message-opens')
    ->name('communications.opened');
