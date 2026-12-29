<?php

use App\Modules\Contacts\Http\Controllers\CompanyAssetController;
use App\Modules\Contacts\Http\Controllers\CompanyController;
use App\Modules\Contacts\Http\Controllers\ContactController;
use App\Modules\Contacts\Http\Controllers\ContactErasureController;
use App\Modules\Contacts\Http\Controllers\ContactExportController;
use App\Modules\Contacts\Http\Controllers\ContactMergeController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Contacts routes (DES-0007 "Contacts", TASK-0049, TASK-0061, TASK-0066,
| TASK-0078)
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
    Route::post('export', ContactExportController::class)->middleware('throttle:10,1,list-export')->name('export');
    // With deleted ones, because a merged contact leads to its survivor.
    Route::get('{contact}', [ContactController::class, 'show'])->whereNumber('contact')->withTrashed()->name('show');
    Route::put('{contact}', [ContactController::class, 'update'])->whereNumber('contact')->name('update');
    Route::delete('{contact}', [ContactController::class, 'destroy'])->whereNumber('contact')->name('destroy');
    Route::middleware(RequirePassword::class)->group(function (): void {
        Route::get('{contact}/erase', [ContactErasureController::class, 'show'])->whereNumber('contact')->name('erase.show');
        Route::delete('{contact}/personal-data', [ContactErasureController::class, 'destroy'])->whereNumber('contact')->name('erase');
    });
    Route::get('{contact}/merge/{other}', [ContactMergeController::class, 'show'])->whereNumber(['contact', 'other'])->withTrashed()->name('merge.show');
    Route::post('{contact}/merge', [ContactMergeController::class, 'store'])->whereNumber('contact')->name('merge');
});

// Companies and what they own (DES-0026), with CompanyPolicy.
Route::middleware(['auth', 'verified', 'module:contacts'])->prefix('companies')->whereNumber(['company', 'contact', 'asset'])->name('companies.')->group(function (): void {
    Route::get('/', [CompanyController::class, 'index'])->name('index');
    Route::post('/', [CompanyController::class, 'store'])->name('store');
    Route::get('{company}', [CompanyController::class, 'show'])->name('show');
    Route::put('{company}', [CompanyController::class, 'update'])->name('update');
    Route::delete('{company}', [CompanyController::class, 'destroy'])->name('destroy');
    Route::put('{company}/terms', [CompanyController::class, 'updateTerms'])->name('terms');
    Route::post('{company}/contacts', [CompanyController::class, 'addContact'])->name('contacts.store');
    Route::delete('{company}/contacts/{contact}', [CompanyController::class, 'removeContact'])->name('contacts.destroy');
    Route::scopeBindings()->prefix('{company}/assets')->name('assets.')->group(function (): void {
        Route::post('/', [CompanyAssetController::class, 'store'])->name('store');
        Route::put('{asset}', [CompanyAssetController::class, 'update'])->name('update');
        Route::post('{asset}/archive', [CompanyAssetController::class, 'archive'])->name('archive');
        Route::post('{asset}/unarchive', [CompanyAssetController::class, 'unarchive'])->name('unarchive');
    });
});
