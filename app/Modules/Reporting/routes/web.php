<?php

use App\Modules\Reporting\Http\Controllers\ReportController;
use App\Modules\Reporting\Queries\Reports;
use App\Modules\Reporting\ReportingModule;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Reporting routes (DES-0024, TASK-0240)
|--------------------------------------------------------------------------
|
| Loaded by ReportingServiceProvider inside the "web" middleware group.
| `ReportRequest` authorises both; an export needs a permission of its own.
|
*/

Route::middleware(['auth', 'verified', 'module:'.ReportingModule::key()])->prefix('reports')->name('reporting.reports.')->group(function (): void {
    Route::get('{report?}', [ReportController::class, 'show'])->name('show');
    Route::post('{report}/export/{format}', [ReportController::class, 'export'])
        ->middleware(['can:'.Reports::EXPORT_PERMISSION, 'throttle:10,1,list-export'])
        ->name('export');
});
