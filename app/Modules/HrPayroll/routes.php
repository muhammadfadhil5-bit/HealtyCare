<?php

use App\Modules\HrPayroll\Http\LeaveController;
use App\Modules\HrPayroll\Http\PayrollController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:hr.view'])->prefix('payroll')->name('payroll.')->group(function () {
    Route::get('/', [PayrollController::class, 'home'])->name('home');
    Route::get('/gaji', [PayrollController::class, 'index'])->name('index');
    Route::get('/slips/{id}', [PayrollController::class, 'slip'])->name('slip');
    Route::post('/defaults', [PayrollController::class, 'seedDefaults'])->name('defaults');
    Route::get('/leaves', [LeaveController::class, 'index'])->name('leaves');
    Route::post('/leaves/{id}', [LeaveController::class, 'decide'])->name('leaves.decide');
    Route::post('/run', [PayrollController::class, 'run'])->name('run');
});
