<?php

use App\Modules\Ai\AiModule;
use App\Modules\Ai\Http\Controllers\DealSummaryController;
use App\Modules\Ai\Http\Controllers\ReplyDraftController;
use App\Modules\Ai\Queries\AiHelp;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AI help routes (DES-0045)
|--------------------------------------------------------------------------
|
| Loaded by AiServiceProvider inside the "web" middleware group. Every call
| costs money at the AI service, hence the low limits. The settings page uses
| the generic routes of Platform.
|
*/

Route::middleware(['auth', 'verified', 'module:'.AiModule::key(), 'can:'.AiHelp::PERMISSION, 'throttle:10,1'])->prefix('ai')->name('ai.')->group(function (): void {
    Route::post('deals/{deal}/summary', DealSummaryController::class)->whereNumber('deal')->name('deals.summary');
    Route::post('chats/{chat}/draft', [ReplyDraftController::class, 'chat'])->whereNumber('chat')->name('chats.draft');
    Route::post('emails/{thread}/draft', [ReplyDraftController::class, 'email'])->whereNumber('thread')->name('emails.draft');
});
