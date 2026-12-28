<?php

use App\Modules\Assistant\AssistantModule;
use App\Modules\Assistant\Http\Middleware\EnsureMayUseAssistant;
use App\Modules\Assistant\Mcp\AdminServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;

/*
|--------------------------------------------------------------------------
| Addresses Claude calls (DES-0014)
|--------------------------------------------------------------------------
|
| Loaded by AssistantServiceProvider without the "web" middleware group:
| there is no session and no CSRF token here.
|
*/

Route::middleware('module:'.AssistantModule::key())->group(function (): void {
    Mcp::web('mcp', AdminServer::class)
        ->middleware(['auth:api', EnsureMayUseAssistant::class, 'throttle:120,1,assistant'])
        ->name('assistant.mcp');

    Route::middleware('throttle:30,1,assistant-oauth')->group(function (): void {
        // Discovery and the registration of a client.
        Mcp::oauthRoutes();

        Route::post('oauth/token', [AccessTokenController::class, 'issueToken'])->name('passport.token');
    });
});
