<?php

use App\Modules\Catalogue\Http\Controllers\ItemController;
use App\Modules\Catalogue\Http\Controllers\ItemExportController;
use App\Modules\Catalogue\Http\Controllers\ItemSearchController;
use App\Modules\Catalogue\Http\Controllers\PriceChangeController;
use App\Modules\Catalogue\Http\Controllers\PromotionController;
use App\Modules\Catalogue\Http\Controllers\StockController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Catalogue routes (DES-0009 "Catalogue", DES-0027, TASK-0094, TASK-0095)
|--------------------------------------------------------------------------
|
| Loaded by CatalogueServiceProvider inside the "web" middleware group. The
| controllers authorise every route with the catalogue permissions.
|
*/

Route::middleware(['auth', 'verified', 'module:catalogue'])->prefix('catalogue')->name('catalogue.items.')->group(function (): void {
    Route::get('/', [ItemController::class, 'index'])->name('index');
    Route::post('/', [ItemController::class, 'store'])->name('store');
    Route::post('export', ItemExportController::class)->middleware('throttle:10,1,list-export')->name('export');
    Route::get('search', ItemSearchController::class)->name('search');
    Route::get('{item}', [ItemController::class, 'show'])->whereNumber('item')->name('show');
    Route::put('{item}', [ItemController::class, 'update'])->whereNumber('item')->name('update');
    Route::post('{item}/archive', [ItemController::class, 'archive'])->whereNumber('item')->name('archive');
    Route::post('{item}/unarchive', [ItemController::class, 'unarchive'])->whereNumber('item')->name('unarchive');
    Route::post('{item}/stock', [StockController::class, 'store'])->whereNumber('item')->name('stock');
    Route::post('{item}/stock/stop', [StockController::class, 'stop'])->whereNumber('item')->name('stock.stop');
});

Route::middleware(['auth', 'verified', 'module:catalogue'])->prefix('catalogue/price-changes')->name('catalogue.price-changes.')->group(function (): void {
    Route::post('preview', [PriceChangeController::class, 'preview'])->name('preview');
    Route::post('/', [PriceChangeController::class, 'store'])->name('store');
    Route::post('{priceChange}/resume', [PriceChangeController::class, 'resume'])->whereNumber('priceChange')->name('resume');
});

Route::middleware(['auth', 'verified', 'module:catalogue'])->prefix('catalogue/promotions')->name('catalogue.promotions.')->group(function (): void {
    Route::get('/', [PromotionController::class, 'index'])->name('index');
    Route::post('/', [PromotionController::class, 'store'])->name('store');
    Route::put('{promotion}', [PromotionController::class, 'update'])->whereNumber('promotion')->name('update');
});
