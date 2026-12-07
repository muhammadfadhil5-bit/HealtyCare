<?php

use App\Modules\Insurance\Http\ClaimController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:insurance.view'])->group(function () {
    Route::get('/penjamin', [ClaimController::class, 'home'])->name('insurance.home');
    Route::get('/claims', [ClaimController::class, 'index'])->name('claims.index');
    Route::post('/claims/generate', [ClaimController::class, 'generate'])->name('claims.generate');
});
