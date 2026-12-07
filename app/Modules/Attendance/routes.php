<?php

use App\Modules\Attendance\Http\AttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:attendance.view'])->prefix('attendance')->name('attendance.')->group(function () {
    Route::get('/', [AttendanceController::class, 'index'])->name('index');
    Route::post('/check-in', [AttendanceController::class, 'checkIn'])->name('in');
    Route::post('/check-out', [AttendanceController::class, 'checkOut'])->name('out');
    Route::get('/recap', [AttendanceController::class, 'recap'])->name('recap');
});
