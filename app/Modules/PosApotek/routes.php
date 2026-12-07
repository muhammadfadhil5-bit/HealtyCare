<?php

use App\Modules\PosApotek\Http\PosController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:pos.view'])->prefix('pos')->name('pos.')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('index');
    Route::post('/sales', [PosController::class, 'store'])->name('store');
    Route::get('/sales/{sale}', [PosController::class, 'show'])->name('show');
    Route::post('/sales/{sale}/void', [PosController::class, 'void'])->middleware('can:billing.void')->name('void');
});
