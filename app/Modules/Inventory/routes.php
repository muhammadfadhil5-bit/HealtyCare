<?php

use App\Modules\Inventory\Http\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:inventory.view'])->prefix('stock')->name('stock.')->group(function () {
    Route::get('/', [StockController::class, 'index'])->name('index');
    Route::post('/distributions/{id}/receive', [StockController::class, 'receive'])->name('receive');
    Route::post('/opname', [StockController::class, 'opname'])->name('opname');
    Route::post('/opname/{id}/decide', [StockController::class, 'decideOpname'])->middleware('can:inventory.opname.approve')->name('opname.decide');
    Route::post('/requests', [StockController::class, 'minRequest'])->name('request');
    Route::post('/returns', [StockController::class, 'returnToCentral'])->name('return');
});
