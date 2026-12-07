<?php

use App\Modules\HrPayroll\Http\LeaveController;
use App\Modules\HrPayroll\Http\PayrollController;
use App\Modules\HrPayroll\Http\SelfServiceController;
use Illuminate\Support\Facades\Route;

// Spec HR / SDM. Data gaji dicek lagi di controller (hr.salary.view, hr.payroll.*).
Route::middleware(['auth', 'can:hr.view'])->prefix('payroll')->name('payroll.')->group(function () {
    Route::get('/', [PayrollController::class, 'home'])->name('home');
    Route::get('/gaji', [PayrollController::class, 'index'])->name('index');
    Route::post('/defaults', [PayrollController::class, 'seedDefaults'])->name('defaults');
    Route::get('/leaves', [LeaveController::class, 'index'])->name('leaves');
    Route::post('/run', [PayrollController::class, 'run'])->name('run');
    Route::post('/submit', [PayrollController::class, 'submit'])->name('submit');
    Route::get('/pengaturan', [PayrollController::class, 'settings'])->name('settings');
    Route::post('/pengaturan', [PayrollController::class, 'proposeRule'])->name('rules.propose');
    Route::get('/kontrak', [PayrollController::class, 'contracts'])->name('contracts');
    Route::post('/keluar', [PayrollController::class, 'markExit'])->name('exit');
    Route::get('/absensi', [PayrollController::class, 'attendance'])->name('attendance');
    Route::post('/absensi/outlet/{outlet}', [PayrollController::class, 'saveGeofence'])->name('geofence');
});

// Persetujuan dan pembayaran gaji oleh Finance; persetujuan aturan PPh 21/BPJS.
Route::middleware('auth')->prefix('payroll')->name('payroll.')->group(function () {
    Route::get('/slips/{id}', [PayrollController::class, 'slip'])->name('slip');
    Route::post('/decide', [PayrollController::class, 'decide'])->name('decide');
    Route::post('/pay', [PayrollController::class, 'pay'])->name('pay');
    Route::post('/pengaturan/{id}', [PayrollController::class, 'decideRule'])->name('rules.decide');
    Route::get('/finance', [PayrollController::class, 'index'])->name('finance');
    Route::get('/aturan', [PayrollController::class, 'settings'])->name('rules');
});

// Atasan (kepala departemen / Admin Outlet) dan SDM memutuskan; tahap dicek di controller.
Route::middleware('auth')->group(function () {
    Route::post('/payroll/leaves/{id}', [LeaveController::class, 'decide'])->name('payroll.leaves.decide');
    Route::post('/payroll/lembur/{id}', [LeaveController::class, 'decideOvertime'])->name('payroll.overtime.decide');
    Route::get('/tim', [LeaveController::class, 'team'])->name('team.index');
    Route::get('/saya', [SelfServiceController::class, 'index'])->name('self.index');
    Route::post('/saya/cuti', [SelfServiceController::class, 'requestLeave'])->name('self.leave');
    Route::get('/saya/slip/{id}', [SelfServiceController::class, 'slip'])->name('self.slip');
});
