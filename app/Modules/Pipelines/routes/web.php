<?php

use App\Modules\Pipelines\Http\Controllers\Admin\PipelineController;
use App\Modules\Pipelines\Http\Controllers\Admin\StageController;
use App\Modules\Pipelines\Http\Controllers\DealController;
use App\Modules\Pipelines\PipelinesModule;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pipelines routes (DES-0007, TASK-0050)
|--------------------------------------------------------------------------
|
| Loaded by PipelinesServiceProvider inside the "web" middleware group. The
| admin routes need `pipelines.pipeline.update`; `module:` comes before
| `can:` so a switched-off module answers 404 (REV-0007). The deal routes
| (TASK-0051) are authorised by DealController and DealPolicy.
|
*/

Route::middleware(['auth', 'verified', 'module:'.PipelinesModule::key()])->prefix('deals')->name('deals.')->group(function (): void {
    Route::get('/', [DealController::class, 'index'])->name('index');
    Route::get('{deal}', [DealController::class, 'show'])->whereNumber('deal')->name('show');
    Route::put('{deal}', [DealController::class, 'update'])->whereNumber('deal')->name('update');
    Route::put('{deal}/owner', [DealController::class, 'changeOwner'])->whereNumber('deal')->name('owner');
    Route::delete('{deal}', [DealController::class, 'destroy'])->whereNumber('deal')->name('destroy');
});

Route::middleware(['auth', 'verified', 'module:'.PipelinesModule::key(), 'can:pipelines.pipeline.update', 'admin.navigation'])
    ->prefix('admin/pipelines')
    ->name('pipelines.admin.')
    ->group(function (): void {
        Route::get('/', [PipelineController::class, 'index'])->name('index');
        Route::post('/', [PipelineController::class, 'store'])->name('store');
        Route::put('order', [PipelineController::class, 'reorder'])->name('reorder');
        Route::put('{pipeline}', [PipelineController::class, 'update'])->whereNumber('pipeline')->name('update');
        Route::post('{pipeline}/default', [PipelineController::class, 'makeDefault'])->whereNumber('pipeline')->name('default');
        Route::post('{pipeline}/archive', [PipelineController::class, 'archive'])->whereNumber('pipeline')->name('archive');
        Route::post('{pipeline}/unarchive', [PipelineController::class, 'unarchive'])->whereNumber('pipeline')->name('unarchive');

        Route::post('{pipeline}/stages', [StageController::class, 'store'])->whereNumber('pipeline')->name('stages.store');
        Route::put('{pipeline}/stages/order', [StageController::class, 'reorder'])->whereNumber('pipeline')->name('stages.reorder');
        Route::put('stages/{stage}', [StageController::class, 'update'])->whereNumber('stage')->name('stages.update');
        Route::post('stages/{stage}/archive', [StageController::class, 'archive'])->whereNumber('stage')->name('stages.archive');
        Route::post('stages/{stage}/unarchive', [StageController::class, 'unarchive'])->whereNumber('stage')->name('stages.unarchive');
    });
