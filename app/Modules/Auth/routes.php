<?php

use App\Modules\Auth\Http\LoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));
Route::get('/login', [LoginController::class, 'show'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'store'])->middleware(['guest', 'throttle:10,1']);
Route::post('/dev/mode', [LoginController::class, 'switchMode'])->name('dev.mode');
Route::post('/logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');
Route::middleware('auth')->group(function () {
    Route::get('/account/password/change', [\App\Modules\Users\Http\UserController::class, 'passwordChangeForm'])->name('account.password.change');
    Route::put('/account/password/change', [\App\Modules\Users\Http\UserController::class, 'passwordChange'])->name('account.password.update');
});

Route::get('/2fa/challenge', [LoginController::class, 'challenge'])->name('2fa.challenge')->middleware('guest');
Route::post('/2fa/challenge', [LoginController::class, 'verify'])->middleware(['guest', 'throttle:10,1']);
Route::middleware('auth')->prefix('account/2fa')->group(function () {
    Route::get('/', [LoginController::class, 'twoFactor'])->name('2fa.setup');
    Route::post('/enable', [LoginController::class, 'enable'])->name('2fa.enable');
    Route::post('/disable', [LoginController::class, 'disable'])->name('2fa.disable');
});
