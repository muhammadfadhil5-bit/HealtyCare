<?php

use App\Modules\Dashboard\Http\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/dashboard', DashboardController::class)->name('dashboard');
Route::middleware('auth')->prefix('dashboard/owner')->name('dashboard.owner.')->group(function () {
    Route::get('/keuangan', [\App\Modules\Dashboard\Http\OwnerDashboardController::class, 'finance'])->name('finance');
    Route::get('/ekspor/{format}', [\App\Modules\Dashboard\Http\OwnerDashboardController::class, 'export'])->name('export');
});
// Spec Integrasi §7: Tugas Saya — semua serah terima yang menunggu user ini (cloud).
Route::middleware(['auth', 'can:tasks.view'])->get('/tugas-saya', function () {
    \App\Core\Integration\Handoffs::refresh();

    return view('dashboard::tasks', ['rows' => \App\Core\Integration\Handoffs::forUser(request()->user())]);
})->name('tasks.index');
