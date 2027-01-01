<?php

use App\Modules\Scheduling\Http\Controllers\Admin\TechnicianController;
use App\Modules\Scheduling\Http\Controllers\Admin\VehicleController;
use App\Modules\Scheduling\Http\Controllers\BookingController;
use App\Modules\Scheduling\Http\Controllers\CalendarController;
use App\Modules\Scheduling\Http\Controllers\DispatchController;
use App\Modules\Scheduling\Http\Controllers\JobSheetController;
use App\Modules\Scheduling\Http\Controllers\ServiceReminderController;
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

    Route::post('contacts/{contact}/service-reminders', [ServiceReminderController::class, 'store'])->whereNumber('contact')->name('service-reminders.store');

    Route::prefix('scheduling')->group(function (): void {
        Route::prefix('service-reminders')->whereNumber('reminder')->name('service-reminders.')->group(function (): void {
            Route::get('/', [ServiceReminderController::class, 'index'])->name('index');
            Route::put('{reminder}', [ServiceReminderController::class, 'update'])->name('update');
            Route::post('{reminder}/dismiss', [ServiceReminderController::class, 'dismiss'])->name('dismiss');
        });

        Route::get('calendar', [CalendarController::class, 'index'])->name('calendar');
        Route::get('dispatch', [DispatchController::class, 'index'])->name('dispatch');
        Route::get('dispatch/map', [DispatchController::class, 'map'])->name('dispatch.map');
        Route::get('my-jobs', [CalendarController::class, 'myJobs'])->name('my-jobs');

        Route::prefix('bookings/{booking}')->whereNumber(['booking', 'photo'])->name('bookings.')->group(function (): void {
            Route::get('/', [BookingController::class, 'show'])->name('show');
            Route::put('/', [BookingController::class, 'update'])->name('update');
            Route::get('time', [BookingController::class, 'editTime'])->name('time.edit');
            Route::put('time', [BookingController::class, 'updateTime'])->name('time.update');
            Route::put('dispatch', [DispatchController::class, 'update'])->name('dispatch');
            Route::post('cancel', [BookingController::class, 'cancel'])->name('cancel');
            Route::post('on-the-way', [BookingController::class, 'leave'])->name('leave');
            Route::post('complete', [BookingController::class, 'complete'])->name('complete');
            Route::put('checklist', [JobSheetController::class, 'tick'])->name('checklist.update');
            Route::post('photos', [JobSheetController::class, 'storePhoto'])->name('photos.store');
            Route::get('photos/{photo}', [JobSheetController::class, 'photo'])->name('photos.show');
            Route::delete('photos/{photo}', [JobSheetController::class, 'destroyPhoto'])->name('photos.destroy');
            Route::get('signature', [JobSheetController::class, 'signature'])->name('signature.show');
            Route::post('signature', [JobSheetController::class, 'sign'])->name('signature.store');
        });
    });

    Route::middleware(['can:'.Technician::UPDATE_PERMISSION, 'admin.navigation'])
        ->prefix('admin/vehicles')->whereNumber('vehicle')->name('vehicles.')
        ->group(function (): void {
            Route::get('/', [VehicleController::class, 'index'])->name('index');
            Route::post('/', [VehicleController::class, 'store'])->name('store');
            Route::put('{vehicle}', [VehicleController::class, 'update'])->name('update');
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
