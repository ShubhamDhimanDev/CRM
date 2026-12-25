<?php

use App\Modules\Automation\Http\Controllers\Admin\LogController;
use App\Modules\Automation\Http\Controllers\Admin\RuleController;
use App\Modules\Automation\Listeners\NotifyRuleFailed;
use App\Modules\Automation\Queries\AutomationLog;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('admin/automation')->name('automation.')->group(function (): void {
    Route::middleware(['can:'.NotifyRuleFailed::PERMISSION, 'admin.navigation'])
        ->prefix('rules')->whereNumber('rule')->name('rules.')
        ->group(function (): void {
            Route::get('/', [RuleController::class, 'index'])->name('index');
            Route::put('{rule}', [RuleController::class, 'update'])->name('update');
            Route::put('{rule}/active', [RuleController::class, 'setActive'])->name('active');
        });

    Route::get('log', [LogController::class, 'index'])
        ->middleware(['can:'.AutomationLog::VIEW_PERMISSION, 'admin.navigation'])
        ->name('log.index');
});
