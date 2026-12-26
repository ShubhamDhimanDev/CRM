<?php

use App\Modules\Scheduling\Http\Controllers\Admin\TechnicianController;
use App\Modules\Scheduling\Http\Controllers\BookingController;
use App\Modules\Scheduling\Http\Controllers\CalendarController;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\SchedulingModule;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Scheduling routes (DES-0010)
|--------------------------------------------------------------------------
|
| Loaded by SchedulingServiceProvider inside the "web" middleware group. The
| controllers authorise the routes of bookings; `module:` comes before `can:`
| so a switched-off module answers 404.
|
*/

Route::middleware(['auth', 'verified', 'module:'.SchedulingModule::key()])->name('scheduling.')->group(function (): void {
    Route::prefix('deals/{deal}/bookings')->whereNumber('deal')->name('bookings.')->group(function (): void {
        Route::get('create', [BookingController::class, 'create'])->name('create');
        Route::post('/', [BookingController::class, 'store'])->name('store');
    });

    Route::prefix('scheduling')->group(function (): void {
        Route::get('calendar', [CalendarController::class, 'index'])->name('calendar');
        Route::get('my-jobs', [CalendarController::class, 'myJobs'])->name('my-jobs');

        Route::prefix('bookings/{booking}')->whereNumber('booking')->name('bookings.')->group(function (): void {
            Route::get('/', [BookingController::class, 'show'])->name('show');
            Route::put('/', [BookingController::class, 'update'])->name('update');
            Route::get('time', [BookingController::class, 'editTime'])->name('time.edit');
            Route::put('time', [BookingController::class, 'updateTime'])->name('time.update');
            Route::post('cancel', [BookingController::class, 'cancel'])->name('cancel');
            Route::post('complete', [BookingController::class, 'complete'])->name('complete');
        });
    });

    Route::middleware(['can:'.Technician::UPDATE_PERMISSION, 'admin.navigation'])
        ->prefix('admin/technicians')->whereNumber(['technician', 'block'])->name('technicians.')
        ->group(function (): void {
            Route::get('/', [TechnicianController::class, 'index'])->name('index');
            Route::post('/', [TechnicianController::class, 'store'])->name('store');
            Route::put('order', [TechnicianController::class, 'reorder'])->name('reorder');
            Route::put('{technician}', [TechnicianController::class, 'update'])->name('update');
            Route::post('{technician}/blocks', [TechnicianController::class, 'storeBlock'])->name('blocks.store');
            Route::put('{technician}/blocks/{block}', [TechnicianController::class, 'updateBlock'])->name('blocks.update');
            Route::delete('{technician}/blocks/{block}', [TechnicianController::class, 'destroyBlock'])->name('blocks.destroy');
        });
});
