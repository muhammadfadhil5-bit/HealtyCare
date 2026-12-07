<?php

use App\Modules\BookingDesk\Http\DeskController;
use App\Modules\BookingDesk\Http\NotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:booking.view'])->prefix('booking-desk')->name('bookingdesk.')->group(function () {
    Route::get('/', [DeskController::class, 'index'])->name('index');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/{notification}/archive', [NotificationController::class, 'archive'])->name('notifications.archive');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('/{booking}/check-in', [DeskController::class, 'checkIn'])->name('checkin');
    Route::get('/{booking}/register', [DeskController::class, 'registerForm'])->name('register.form');
    Route::post('/{booking}/register', [DeskController::class, 'register'])->name('register');
    Route::post('/{booking}/cancel', [DeskController::class, 'cancel'])->name('cancel');
});
