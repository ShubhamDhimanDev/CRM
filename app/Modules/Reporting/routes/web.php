<?php

use App\Modules\Reporting\Http\Controllers\AdSpendController;
use App\Modules\Reporting\Http\Controllers\ReportController;
use App\Modules\Reporting\Models\AdSpend;
use App\Modules\Reporting\Queries\Reports;
use App\Modules\Reporting\ReportingModule;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Reporting routes (DES-0024, TASK-0240, TASK-0280)
|--------------------------------------------------------------------------
|
| Loaded by ReportingServiceProvider inside the "web" middleware group.
| `ReportRequest` authorises both; an export needs a permission of its own.
| Ad spend comes first, as a report can have any name in the address.
|
*/

Route::middleware(['auth', 'verified', 'module:'.ReportingModule::key(), 'can:'.AdSpend::VIEW_PERMISSION])->prefix('reports/ad-spend')->name('reporting.ad-spend.')->group(function (): void {
    Route::get('/', [AdSpendController::class, 'index'])->name('index');
    Route::post('export', [AdSpendController::class, 'export'])->middleware('throttle:10,1,list-export')->name('export');
    Route::get('{spend}', [AdSpendController::class, 'show'])->whereNumber('spend')->name('show');

    Route::middleware('can:'.AdSpend::UPDATE_PERMISSION)->group(function (): void {
        Route::post('/', [AdSpendController::class, 'store'])->name('store');
        Route::put('{spend}', [AdSpendController::class, 'update'])->whereNumber('spend')->name('update');
        Route::delete('{spend}', [AdSpendController::class, 'destroy'])->whereNumber('spend')->name('destroy');
    });
});

Route::middleware(['auth', 'verified', 'module:'.ReportingModule::key()])->prefix('reports')->name('reporting.reports.')->group(function (): void {
    Route::get('{report?}', [ReportController::class, 'show'])->name('show');
    Route::post('{report}/export/{format}', [ReportController::class, 'export'])
        ->middleware(['can:'.Reports::EXPORT_PERMISSION, 'throttle:10,1,list-export'])
        ->name('export');
});
