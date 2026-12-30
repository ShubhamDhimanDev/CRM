<?php

use App\Modules\Portal\Http\Controllers\PortalController;
use App\Modules\Portal\Http\Controllers\PortalEmailApprovalController;
use App\Modules\Portal\Http\Controllers\PortalSignInController;
use App\Modules\Portal\Http\Middleware\ProtectPortalPages;
use App\Modules\Portal\Http\Middleware\RequirePortalCustomer;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Customer portal routes (DES-0031, TASK-0310, TASK-0311)
|--------------------------------------------------------------------------
|
| Loaded by PortalServiceProvider inside the "web" middleware group. These
| are for customers, who have no user account: `RequirePortalCustomer`
| guards them, and the queries take only what belongs to that customer.
| Only the approval of a new email address is for staff.
|
*/

Route::prefix('portal')
    ->name('portal.')
    ->middleware(['module:portal', 'throttle:public-links', ProtectPortalPages::class])
    ->group(function (): void {
        Route::get('sign-in', [PortalSignInController::class, 'create'])->name('sign-in');
        Route::post('sign-in', [PortalSignInController::class, 'store'])->middleware('throttle:portal-sign-in')->name('sign-in.store');
        Route::get('enter/{token}', [PortalSignInController::class, 'confirm'])->where('token', '[A-Za-z0-9]{40}')->name('enter');
        Route::post('enter/{token}', [PortalSignInController::class, 'enter'])->where('token', '[A-Za-z0-9]{40}')->name('enter.store');
        Route::post('sign-out', [PortalSignInController::class, 'destroy'])->name('sign-out');

        Route::middleware(RequirePortalCustomer::class)->group(function (): void {
            Route::get('/', [PortalController::class, 'overview'])->name('overview');

            Route::middleware('module:quotes')->group(function (): void {
                Route::get('quotes', [PortalController::class, 'quotes'])->name('quotes');
                Route::get('quotes/{quote}', [PortalController::class, 'openQuote'])->whereNumber('quote')->name('quotes.open');
            });

            Route::middleware('module:billing')->group(function (): void {
                Route::get('invoices', [PortalController::class, 'invoices'])->name('invoices');
                Route::get('invoices/{invoice}', [PortalController::class, 'openInvoice'])->whereNumber('invoice')->name('invoices.open');
            });

            Route::get('bookings', [PortalController::class, 'bookings'])->middleware('module:scheduling')->name('bookings');
        });
    });

Route::post('contacts/{contact}/portal-email', [PortalEmailApprovalController::class, 'store'])
    ->middleware(['auth', 'verified', 'module:portal'])
    ->whereNumber('contact')
    ->name('portal.email.approve');
