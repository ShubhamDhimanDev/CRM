<?php

/*
|--------------------------------------------------------------------------
| Integrations routes
|--------------------------------------------------------------------------
|
| Loaded by IntegrationsServiceProvider inside the "web" middleware group.
| The connections admin page (DES-0004 "Authorization & tenancy"); the
| controller authorises every action through IntegrationConnectionPolicy.
| Webhooks have their own file, webhooks.php; the OAuth routes come with the
| first adapter that needs them.
|
*/

use App\Modules\Integrations\Http\Controllers\Admin\ConnectionController;
use App\Modules\Integrations\Http\Controllers\Admin\ProviderAccountController;
use App\Modules\Integrations\Http\Controllers\Admin\ProviderAppController;
use App\Modules\Integrations\Http\Controllers\OAuthController;
use App\Modules\Integrations\IntegrationsModule;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'module:'.IntegrationsModule::key(), 'admin.navigation'])
    ->prefix('admin/integrations')
    ->group(function (): void {
        Route::get('connections', [ConnectionController::class, 'index'])->name('integrations.connections.index');
        Route::post('connections', [ConnectionController::class, 'store'])->name('integrations.connections.store');
        Route::put('connections/{connection}', [ConnectionController::class, 'update'])->name('integrations.connections.update');
        Route::post('connections/{connection}/check', [ConnectionController::class, 'check'])->name('integrations.connections.check');
        Route::delete('connections/{connection}', [ConnectionController::class, 'destroy'])->name('integrations.connections.destroy');

        Route::get('{provider}/app', [ProviderAppController::class, 'edit'])->name('integrations.apps.edit');
        Route::put('{provider}/app', [ProviderAppController::class, 'update'])->name('integrations.apps.update');
        Route::get('{provider}/accounts', [ProviderAccountController::class, 'index'])->name('integrations.accounts.index');
        Route::post('{provider}/accounts', [ProviderAccountController::class, 'store'])->name('integrations.accounts.store');
    });

/*
 * The provider's own pages send the administrator back here; the callback is
 * the address registered in the client's app.
 */
Route::middleware(['auth', 'verified', 'module:'.IntegrationsModule::key()])
    ->prefix('integrations')
    ->group(function (): void {
        Route::get('{provider}/connect', [OAuthController::class, 'redirect'])->name('integrations.oauth.redirect');
        Route::get('{provider}/callback', [OAuthController::class, 'callback'])->name('integrations.oauth.callback');
    });
