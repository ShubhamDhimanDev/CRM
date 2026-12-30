<?php

use App\Modules\Activities\ActivitiesModule;
use App\Modules\Activities\Http\Controllers\PhoneCallController;
use App\Modules\Activities\Http\Controllers\TaskController;
use App\Modules\Activities\Http\Controllers\TimelineController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'module:'.ActivitiesModule::key()])->group(function (): void {
    Route::prefix('timeline/{target}/{id}')
        ->where(['target' => '[a-z_]+\.[a-z_]+', 'id' => '[0-9]+'])
        ->name('activities.timeline.')
        ->group(function (): void {
            Route::get('/', [TimelineController::class, 'index'])->name('index');
            Route::post('notes', [TimelineController::class, 'storeNote'])->name('notes.store');
            Route::post('calls', [TimelineController::class, 'storeCall'])->name('calls.store');
            Route::post('phone-calls', [PhoneCallController::class, 'store'])->middleware('throttle:10,1')->name('phone-calls.store');
            Route::get('tasks', [TaskController::class, 'forRecord'])->name('tasks.index');
        });

    Route::put('notes/{note}', [TimelineController::class, 'updateNote'])->whereNumber('note')->name('activities.notes.update');
    Route::delete('notes/{note}', [TimelineController::class, 'destroyNote'])->whereNumber('note')->name('activities.notes.destroy');
    Route::delete('calls/{call}', [TimelineController::class, 'destroyCall'])->whereNumber('call')->name('activities.calls.destroy');

    Route::prefix('tasks')->name('activities.tasks.')->group(function (): void {
        Route::get('/', [TaskController::class, 'index'])->name('index');
        Route::get('all', [TaskController::class, 'all'])->name('all');
        Route::get('options', [TaskController::class, 'options'])->name('options');
        Route::get('{task}', [TaskController::class, 'show'])->whereNumber('task')->name('show');
        Route::post('/', [TaskController::class, 'store'])->name('store');
        Route::put('{task}', [TaskController::class, 'update'])->whereNumber('task')->name('update');
        Route::post('{task}/complete', [TaskController::class, 'complete'])->whereNumber('task')->name('complete');
        Route::post('{task}/cancel', [TaskController::class, 'cancel'])->whereNumber('task')->name('cancel');
        Route::delete('{task}', [TaskController::class, 'destroy'])->whereNumber('task')->name('destroy');
    });
});
