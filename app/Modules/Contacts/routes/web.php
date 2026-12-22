<?php

use App\Modules\Contacts\Http\Controllers\ContactController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Contacts routes (DES-0007 "Contacts", TASK-0049)
|--------------------------------------------------------------------------
|
| Loaded by ContactsServiceProvider inside the "web" middleware group. The
| controller authorises every route with the contact permissions and
| ContactPolicy; Contacts is a core module, so it is never switched off.
|
*/

Route::middleware(['auth', 'verified', 'module:contacts'])->prefix('contacts')->name('contacts.')->group(function (): void {
    Route::get('/', [ContactController::class, 'index'])->name('index');
    Route::post('/', [ContactController::class, 'store'])->name('store');
    Route::get('{contact}', [ContactController::class, 'show'])->whereNumber('contact')->name('show');
    Route::put('{contact}', [ContactController::class, 'update'])->whereNumber('contact')->name('update');
    Route::delete('{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->name('destroy');
});
