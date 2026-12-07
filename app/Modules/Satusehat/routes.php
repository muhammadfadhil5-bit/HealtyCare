<?php

use App\Modules\Satusehat\Http\SatusehatController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:satusehat.view'])->prefix('satusehat')->name('satusehat.')->group(function () {
    Route::get('/', [SatusehatController::class, 'home'])->name('home');
    Route::get('/pengiriman', [SatusehatController::class, 'index'])->name('index');
    Route::get('/credentials', [SatusehatController::class, 'credentials'])->middleware('can:outlets.manage')->name('credentials');
    Route::post('/credentials', [SatusehatController::class, 'saveCredentials'])->middleware('can:outlets.manage')->name('credentials.save');
    Route::post('/{submission}/retry', [SatusehatController::class, 'retry'])->middleware('can:satusehat.retry')->name('retry');
});
