<?php

use App\Modules\Accounting\AccountingModule;
use App\Modules\Accounting\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Accounting routes (DES-0035)
|--------------------------------------------------------------------------
|
| Loaded by AccountingServiceProvider inside the "web" middleware group. The
| settings page uses the generic routes of Platform.
|
*/

Route::middleware(['auth', 'verified', 'module:'.AccountingModule::key()])->group(function (): void {
    Route::post('admin/accounting/sync', SyncController::class)->middleware('throttle:6,1')->name('accounting.sync.run');
});
