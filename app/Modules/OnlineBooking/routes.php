<?php

use App\Modules\OnlineBooking\Http\BookingController;
use Illuminate\Support\Facades\Route;

// Halaman publik: pasien memilih cabang
Route::get('/booking', [BookingController::class, 'form'])->name('booking.form');
Route::get('/booking/schedules', [BookingController::class, 'schedules'])->middleware('throttle:60,1')->name('booking.schedules');
Route::post('/booking', [BookingController::class, 'submit'])->middleware('throttle:10,1')->name('booking.submit');

Route::middleware(['auth', 'can:booking.view'])->group(function () {
    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('/bookings/{booking}/status', [BookingController::class, 'status'])->name('bookings.status');
});
