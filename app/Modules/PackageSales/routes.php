<?php

use App\Modules\PackageSales\Http\PackageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:registration.view'])->prefix('packages')->name('packages.')->group(function () {
    Route::get('/', [PackageController::class, 'index'])->name('index');
    Route::post('/', [PackageController::class, 'sell'])->name('sell');
    Route::post('/{id}/use', [PackageController::class, 'useSession'])->name('use');
});
