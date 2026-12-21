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

use App\Modules\Platform\Http\Controllers\AcceptInvitationController;
use App\Modules\Platform\Http\Controllers\Admin\AdminHomeController;
use App\Modules\Platform\Http\Controllers\Admin\InvitationController;
use App\Modules\Platform\Http\Controllers\Admin\ModuleController;
use App\Modules\Platform\Http\Controllers\Admin\SettingsSectionController;
use App\Modules\Platform\Http\Controllers\Admin\UserController;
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

    /*
    | Users and invitations (DES-0003 "Users and invitations", TASK-0020); the
    | pages are TASK-0024. The Actions re-check the delegation limits.
    */
    Route::middleware('can:platform.user.invite')->group(function (): void {
        Route::post('platform/invitations', [InvitationController::class, 'store'])->name('platform.invitations.store');
        Route::post('platform/invitations/{invitation}/resend', [InvitationController::class, 'resend'])->name('platform.invitations.resend');
        Route::delete('platform/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('platform.invitations.destroy');
    });

    Route::middleware('can:platform.user.update')->group(function (): void {
        Route::put('platform/users/{user}/roles', [UserController::class, 'updateRoles'])->name('platform.users.roles.update');
        Route::put('platform/users/{user}/teams', [UserController::class, 'updateTeams'])->name('platform.users.teams.update');
        Route::post('platform/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('platform.users.deactivate');
        Route::post('platform/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('platform.users.reactivate');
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

/*
| Invitation acceptance (DES-0003 "Users and invitations", TASK-0020): a
| guest page, rate limited to 10 requests a minute per IP. The page is
| TASK-0025.
*/
Route::middleware(['guest', 'throttle:invitations'])->group(function (): void {
    Route::get('invitations/{token}', [AcceptInvitationController::class, 'show'])->name('platform.invitations.show');
    Route::post('invitations/{token}', [AcceptInvitationController::class, 'store'])->name('platform.invitations.accept');
});
