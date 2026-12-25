<?php

use App\Modules\Quotes\Http\Controllers\PublicQuoteController;
use App\Modules\Quotes\Http\Controllers\QuoteController;
use App\Modules\Quotes\Http\Controllers\QuoteDeliveryController;
use App\Modules\Quotes\Http\Controllers\QuoteExportController;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Quotes routes (DES-0009 "Quotes", TASK-0097, TASK-0098)
|--------------------------------------------------------------------------
|
| Loaded by QuotesServiceProvider inside the "web" middleware group. The
| controllers authorise every route.
|
*/

Route::middleware(['auth', 'verified', 'module:quotes'])->group(function (): void {
    Route::post('deals/{deal}/quotes', [QuoteController::class, 'store'])->whereNumber('deal')->name('quotes.store');

    Route::prefix('quotes')->name('quotes.')->whereNumber('quote')->group(function (): void {
        Route::get('/', [QuoteController::class, 'index'])->name('index');
        Route::post('export', QuoteExportController::class)->middleware('throttle:10,1,list-export')->name('export');
        Route::post('calculate', [QuoteController::class, 'calculate'])->name('calculate');
        Route::get('{quote}', [QuoteController::class, 'show'])->name('show');
        Route::get('{quote}/edit', [QuoteController::class, 'edit'])->name('edit');
        Route::put('{quote}', [QuoteController::class, 'update'])->name('update');
        Route::get('{quote}/pdf', [QuoteDeliveryController::class, 'pdf'])->middleware('throttle:60,1,quote-pdf')->name('pdf');
        Route::post('{quote}/send', [QuoteDeliveryController::class, 'send'])->name('send');
        Route::post('{quote}/resend', [QuoteDeliveryController::class, 'resend'])->name('resend');
        Route::post('{quote}/revise', [QuoteController::class, 'revise'])->name('revise');
        Route::post('{quote}/cancel', [QuoteController::class, 'cancel'])->name('cancel');
    });
});

// The customer, who is not signed in; the link itself opens the quote.
Route::prefix('p/{token}')
    ->middleware(['throttle:public-links', 'public_link:'.Quote::LINK_PURPOSE])
    ->name('quotes.public.')
    ->group(function (): void {
        Route::get('pdf', [PublicQuoteController::class, 'pdf'])->name('pdf');
        Route::post('accept', [PublicQuoteController::class, 'accept'])->name('accept');
    });
