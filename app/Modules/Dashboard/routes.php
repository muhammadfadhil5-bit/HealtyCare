<?php

use App\Modules\Dashboard\Http\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/dashboard', DashboardController::class)->name('dashboard');
Route::middleware('auth')->prefix('dashboard/owner')->name('dashboard.owner.')->group(function () {
    Route::get('/keuangan', [\App\Modules\Dashboard\Http\OwnerDashboardController::class, 'finance'])->name('finance');
    Route::get('/ekspor/{format}', [\App\Modules\Dashboard\Http\OwnerDashboardController::class, 'export'])->name('export');
});
