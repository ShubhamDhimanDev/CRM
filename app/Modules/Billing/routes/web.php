<?php

use App\Modules\Billing\Http\Controllers\CreditNoteController;
use App\Modules\Billing\Http\Controllers\CreditNoteDocumentController;
use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Http\Controllers\InvoiceDocumentController;
use App\Modules\Billing\Http\Controllers\InvoiceExportController;
use App\Modules\Billing\Http\Controllers\PublicInvoiceController;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Billing routes (DES-0011 "Billing", TASK-0103 to TASK-0105, TASK-0109;
| credit notes: DES-0023)
|--------------------------------------------------------------------------
|
| Loaded by BillingServiceProvider inside the "web" middleware group. The
| controllers authorise every route.
|
*/

Route::middleware(['auth', 'verified', 'module:billing'])->group(function (): void {
    Route::post('deals/{deal}/invoices', [InvoiceController::class, 'store'])->whereNumber('deal')->name('invoices.store');

    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('invoices/export', InvoiceExportController::class)->middleware('throttle:10,1,list-export')->name('invoices.export');

    Route::prefix('invoices/{invoice}')->name('invoices.')->whereNumber('invoice')->group(function (): void {
        Route::get('/', [InvoiceController::class, 'show'])->name('show');
        Route::get('edit', [InvoiceController::class, 'edit'])->name('edit');
        Route::put('/', [InvoiceController::class, 'update'])->name('update');
        Route::delete('/', [InvoiceController::class, 'destroy'])->name('destroy');
        Route::get('pdf', [InvoiceDocumentController::class, 'pdf'])->middleware('throttle:60,1,invoice-pdf')->name('pdf');
        Route::post('issue', [InvoiceDocumentController::class, 'issue'])->name('issue');
        Route::post('send', [InvoiceDocumentController::class, 'send'])->name('send');
        Route::post('void', [InvoiceDocumentController::class, 'void'])->name('void');
        Route::post('calculate', [InvoiceController::class, 'calculate'])->name('calculate');
    });

    Route::prefix('invoices/{invoice}/credit-notes')->name('credit-notes.')->whereNumber('invoice')->group(function (): void {
        Route::get('create', [CreditNoteController::class, 'create'])->name('create');
        Route::post('/', [CreditNoteController::class, 'store'])->name('store');
        Route::post('calculate', [CreditNoteController::class, 'calculate'])->name('calculate');
    });

    Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
    Route::post('credit-notes/export', [CreditNoteDocumentController::class, 'export'])->middleware('throttle:10,1,list-export')->name('credit-notes.export');

    Route::prefix('credit-notes/{creditNote}')->name('credit-notes.')->whereNumber('creditNote')->group(function (): void {
        Route::get('/', [CreditNoteController::class, 'show'])->name('show');
        Route::get('pdf', [CreditNoteDocumentController::class, 'pdf'])->middleware('throttle:60,1,invoice-pdf')->name('pdf');
        Route::post('send', [CreditNoteDocumentController::class, 'send'])->name('send');
        Route::post('void', [CreditNoteDocumentController::class, 'void'])->name('void');
    });
});

// The customer, who is not signed in; the link itself opens the invoice.
Route::middleware(['throttle:public-links', 'public_link:'.Invoice::LINK_PURPOSE])->group(function (): void {
    Route::get('p/{token}/invoice-pdf', [PublicInvoiceController::class, 'pdf'])->name('invoices.public.pdf');
    Route::get('p/{token}/credit-notes/{creditNote}/pdf', [PublicInvoiceController::class, 'creditNotePdf'])
        ->whereNumber('creditNote')
        ->name('credit-notes.public.pdf');
});
