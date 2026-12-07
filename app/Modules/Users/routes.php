<?php

use App\Modules\Users\Http\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:users.access'])->prefix('users')->name('users.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::get('/create', [UserController::class, 'createOutletForm'])->name('create');
    Route::get('/{user}/profile', [UserController::class, 'profile'])->name('profile');
    Route::get('/{user}/reset-history', [UserController::class, 'resetHistory'])->name('reset-history');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::post('/{user}/activate', [UserController::class, 'activate'])->name('activate');
    Route::post('/{user}/toggle', [UserController::class, 'toggle'])->name('toggle');
    Route::post('/{user}/reset-password', [UserController::class, 'resetPassword'])->name('reset-password');
    Route::put('/{user}', [UserController::class, 'update'])->name('update');
});
