<?php

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Http\Controllers\OnlinePaymentController;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Payments\Http\Controllers\ReaderPaymentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Payments routes (DES-0011 "Payments", TASK-0106, TASK-0107)
|--------------------------------------------------------------------------
|
| Loaded by PaymentsServiceProvider inside the "web" middleware group. The
| controller authorises every route.
|
*/

Route::middleware(['auth', 'verified', 'module:payments'])->group(function (): void {
    Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])->whereNumber('invoice')->name('payments.store');
    Route::post('invoices/{invoice}/reader-payments', [ReaderPaymentController::class, 'store'])->whereNumber('invoice')->name('payments.reader.store');
    Route::post('payments/reader/{checkout}/check', [ReaderPaymentController::class, 'check'])->whereNumber('checkout')->name('payments.reader.check');
    Route::post('payments/reader/{checkout}/cancel', [ReaderPaymentController::class, 'cancel'])->whereNumber('checkout')->name('payments.reader.cancel');
    Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->whereNumber('payment')->name('payments.reverse');
    Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->whereNumber('payment')->name('payments.refund');
    Route::post('payments/refunds/{refund}/undo', [PaymentController::class, 'undoRefund'])->whereNumber('refund')->name('payments.refunds.undo');
    Route::post('payments/refunds/{refund}/acknowledge', [PaymentController::class, 'acknowledgeRefund'])->whereNumber('refund')->name('payments.refunds.acknowledge');
});

// The customer, who is not signed in; the link itself opens the invoice.
Route::post('p/{token}/pay', [OnlinePaymentController::class, 'store'])
    ->middleware(['module:payments', 'throttle:public-links', 'throttle:10,1,public-pay', 'public_link:'.Invoice::LINK_PURPOSE])
    ->name('payments.public.pay');
