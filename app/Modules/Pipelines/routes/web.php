<?php

use App\Modules\Pipelines\Http\Controllers\Admin\LostReasonController;
use App\Modules\Pipelines\Http\Controllers\Admin\PipelineController;
use App\Modules\Pipelines\Http\Controllers\Admin\StageController;
use App\Modules\Pipelines\Http\Controllers\BoardController;
use App\Modules\Pipelines\Http\Controllers\DealCloseController;
use App\Modules\Pipelines\Http\Controllers\DealController;
use App\Modules\Pipelines\Http\Controllers\DealExportController;
use App\Modules\Pipelines\Http\Controllers\DealMoveController;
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
    Route::post('export', DealExportController::class)->middleware('throttle:10,1,list-export')->name('export');
    Route::get('lost-reasons', [DealCloseController::class, 'reasons'])->name('lost-reasons');
    Route::get('{deal}', [DealController::class, 'show'])->whereNumber('deal')->name('show');
    Route::put('{deal}', [DealController::class, 'update'])->whereNumber('deal')->name('update');
    Route::put('{deal}/owner', [DealController::class, 'changeOwner'])->whereNumber('deal')->name('owner');
    Route::put('{deal}/assets', [DealController::class, 'updateAssets'])->whereNumber('deal')->name('assets');
    Route::patch('{deal}/stage', [DealMoveController::class, 'stage'])->whereNumber('deal')->name('stage');
    Route::patch('{deal}/pipeline', [DealMoveController::class, 'pipeline'])->whereNumber('deal')->name('pipeline');
    Route::post('{deal}/won', [DealCloseController::class, 'won'])->whereNumber('deal')->name('won');
    Route::post('{deal}/lost', [DealCloseController::class, 'lost'])->whereNumber('deal')->name('lost');
    Route::post('{deal}/reopen', [DealCloseController::class, 'reopen'])->whereNumber('deal')->name('reopen');
    Route::delete('{deal}', [DealController::class, 'destroy'])->whereNumber('deal')->name('destroy');
});

Route::middleware(['auth', 'verified', 'module:'.PipelinesModule::key()])
    ->prefix('pipelines')
    ->whereNumber(['pipeline', 'stage'])
    ->name('pipelines.board.')
    ->group(function (): void {
        Route::get('/', [BoardController::class, 'index'])->name('index');
        Route::get('{pipeline}/board', [BoardController::class, 'show'])->name('show');
        Route::get('{pipeline}/board/stages/{stage}', [BoardController::class, 'column'])->name('column');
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

Route::middleware(['auth', 'verified', 'module:'.PipelinesModule::key(), 'can:pipelines.pipeline.update', 'admin.navigation'])
    ->prefix('admin/lost-reasons')
    ->whereNumber('reason')
    ->name('pipelines.lost-reasons.')
    ->group(function (): void {
        Route::get('/', [LostReasonController::class, 'index'])->name('index');
        Route::post('/', [LostReasonController::class, 'store'])->name('store');
        Route::put('order', [LostReasonController::class, 'reorder'])->name('reorder');
        Route::put('{reason}', [LostReasonController::class, 'update'])->name('update');
        Route::post('{reason}/archive', [LostReasonController::class, 'archive'])->name('archive');
        Route::post('{reason}/unarchive', [LostReasonController::class, 'unarchive'])->name('unarchive');
    });
