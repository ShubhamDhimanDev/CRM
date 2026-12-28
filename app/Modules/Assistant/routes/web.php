<?php

use App\Modules\Assistant\AssistantModule;
use App\Modules\Assistant\Http\Controllers\Admin\ConnectionController;
use App\Modules\Assistant\Http\Middleware\LoadAsFullPage;
use App\Modules\Assistant\Providers\AssistantServiceProvider;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

/*
|--------------------------------------------------------------------------
| Assistant routes in the browser (DES-0014)
|--------------------------------------------------------------------------
|
| Loaded by AssistantServiceProvider inside the "web" middleware group. The
| addresses Claude itself calls are in mcp.php.
|
*/

Route::middleware(['auth', 'verified', 'module:'.AssistantModule::key(), 'can:'.AssistantServiceProvider::PERMISSION])->group(function (): void {
    Route::middleware('admin.navigation')->prefix('admin/assistant')->name('assistant.connections.')->group(function (): void {
        Route::get('/', [ConnectionController::class, 'index'])->name('index');
        Route::delete('connections/{client}', [ConnectionController::class, 'destroy'])->whereUuid('client')->name('destroy');
    });

    /*
    | The consent page of Laravel Passport, with only the routes that
    | connecting Claude needs. The password is asked for because Claude can
    | then open the settings that ask for it, such as the bank details.
    */
    Route::prefix('oauth/authorize')->name('passport.authorizations.')->group(function (): void {
        Route::get('/', [AuthorizationController::class, 'authorize'])->middleware([LoadAsFullPage::class, RequirePassword::class])->name('authorize');
        Route::post('/', [ApproveAuthorizationController::class, 'approve'])->name('approve');
        Route::delete('/', [DenyAuthorizationController::class, 'deny'])->name('deny');
    });
});
