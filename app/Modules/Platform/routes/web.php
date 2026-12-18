<?php

/*
|--------------------------------------------------------------------------
| Platform routes
|--------------------------------------------------------------------------
|
| Loaded by PlatformServiceProvider inside the "web" middleware group.
| Add "auth"/"verified" groups here and name routes
| "platform.<resource>.<action>" (ADR-0005 section 2).
|
*/

use App\Modules\Platform\Http\Controllers\Admin\AdminHomeController;
use App\Modules\Platform\Http\Controllers\Admin\ModuleController;
use App\Modules\Platform\Http\Controllers\Admin\SettingsSectionController;
use App\Modules\Platform\Http\Controllers\BrandImageController;
use App\Modules\Platform\Http\Middleware\ResolveSettingsSection;
use App\Modules\Platform\Http\Middleware\ShareAdminNavigation;
use Illuminate\Support\Facades\Route;

/*
| Admin panel (DES-0002 "Admin panel", TASK-0021). Every page needs its own
| permission; `/admin` sends the user to the first page they may open.
*/
Route::middleware(['auth', 'verified', ShareAdminNavigation::class])->prefix('admin')->group(function (): void {
    Route::get('/', AdminHomeController::class)->name('admin.index');

    Route::middleware('can:platform.module.update')->group(function (): void {
        Route::get('platform/modules', [ModuleController::class, 'index'])->name('platform.modules.index');
        Route::put('platform/modules/{module}', [ModuleController::class, 'update'])->name('platform.modules.update');
    });

    Route::middleware(ResolveSettingsSection::class)->group(function (): void {
        Route::get('{module}/settings/{section}', [SettingsSectionController::class, 'edit'])->name('admin.settings.edit');
        Route::put('{module}/settings/{section}', [SettingsSectionController::class, 'update'])->name('admin.settings.update');
    });
});

/*
| Brand logo and icon uploads for the brand settings section (DES-0002
| "Images", TASK-0022); the controller authorises `platform.settings.update`.
*/
Route::middleware(['auth', 'verified'])->prefix('admin/platform/settings/brand/images')->group(function (): void {
    Route::post('{image}', [BrandImageController::class, 'store'])->name('platform.brand_images.store');
    Route::delete('{image}', [BrandImageController::class, 'destroy'])->name('platform.brand_images.destroy');
});
