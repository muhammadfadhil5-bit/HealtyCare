<?php

use App\Modules\Entities\Http\EntityController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('e/{entity}')->name('entity.')->group(function () {
    Route::get('/', [EntityController::class, 'index'])->name('index');
    Route::get('/export', [EntityController::class, 'export'])->name('export');
    Route::get('/create', [EntityController::class, 'create'])->name('create');
    Route::post('/', [EntityController::class, 'store'])->name('store');
    Route::get('/{id}/edit', [EntityController::class, 'edit'])->name('edit');
    Route::put('/{id}', [EntityController::class, 'update'])->name('update');
    Route::post('/{id}/toggle', [EntityController::class, 'toggle'])->name('toggle');
});
