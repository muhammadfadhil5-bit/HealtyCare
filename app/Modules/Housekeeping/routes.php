<?php

use App\Modules\Housekeeping\Http\HousekeepingController;
use Illuminate\Support\Facades\Route;

// Spec Rawat Inap 13 (K34): status kamar.
Route::middleware(['auth', 'can:housekeeping.view'])->prefix('housekeeping')->name('housekeeping.')->group(function () {
    Route::get('/', [HousekeepingController::class, 'index'])->name('index');
    Route::post('/kamar/{room}/{action}', [HousekeepingController::class, 'update'])->whereIn('action', ['cleaned', 'maintenance', 'maintenance_done'])->name('update');
});
