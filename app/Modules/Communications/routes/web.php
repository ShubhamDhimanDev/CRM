<?php

use App\Modules\Communications\Actions\SaveMessageTemplate;
use App\Modules\Communications\Http\Controllers\Admin\TemplateController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:'.SaveMessageTemplate::PERMISSION, 'admin.navigation'])
    ->prefix('admin/communications/templates')
    ->name('communications.templates.')
    ->group(function (): void {
        Route::get('/', [TemplateController::class, 'index'])->name('index');
        Route::get('{template}/{channel}', [TemplateController::class, 'edit'])->name('edit');
        Route::put('{template}/{channel}', [TemplateController::class, 'update'])->name('update');
        Route::put('{template}/{channel}/active', [TemplateController::class, 'setActive'])->name('active');
        Route::post('{template}/{channel}/preview', [TemplateController::class, 'preview'])->name('preview');
    });
