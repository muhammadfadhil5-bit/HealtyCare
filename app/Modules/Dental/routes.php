<?php

use App\Modules\Dental\Http\DentalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:dental.view', 'poli:Dental'])->prefix('dental')->name('dental.')->group(function () {
    Route::get('/', [DentalController::class, 'index'])->name('index');
    Route::post('/{patient}/record', [DentalController::class, 'record'])->name('record');
});
