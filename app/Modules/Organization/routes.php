<?php

use App\Modules\Organization\Http\OutletController;
use App\Modules\Organization\Http\TariffController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:outlets.manage'])->prefix('outlets')->name('outlets.')->group(function () {
    Route::get('/', [OutletController::class, 'index'])->name('index');
    Route::get('/create', [OutletController::class, 'create'])->name('create');
    Route::post('/', [OutletController::class, 'store'])->name('store');
    Route::get('/{outlet}', [OutletController::class, 'show'])->name('show');
    Route::post('/{outlet}/deactivate', [OutletController::class, 'deactivate'])->name('deactivate');
    Route::post('/{outlet}/reactivate', [OutletController::class, 'reactivate'])->name('reactivate');
    Route::post('/{outlet}/regenerate-token', [OutletController::class, 'regenerateToken'])->name('token');
    Route::post('/{outlet}/revoke-sync', [OutletController::class, 'revokeSync'])->name('revoke-sync');
});

// Tarif dikelola di cloud lalu turun ke outlet lewat sync-pull
Route::middleware(['auth', 'can:tariffs.access'])->prefix('master/tariffs')->group(function () {
    Route::get('/', [TariffController::class, 'index'])->name('billing.tariffs');
    Route::post('/', [TariffController::class, 'store'])->name('billing.tariffs.store');
    Route::put('/{tariff}', [TariffController::class, 'update'])->name('billing.tariffs.update');
    Route::post('/changes/{id}', [TariffController::class, 'decide'])->name('billing.tariffs.decide');
});
