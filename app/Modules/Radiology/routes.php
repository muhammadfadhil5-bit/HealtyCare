<?php

use App\Modules\Radiology\Http\RadiologyController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:radiology.view'])->prefix('radiology')->name('radiology.')->group(function () {
    Route::get('/', [RadiologyController::class, 'index'])->name('index');
    Route::post('/queue/call-next', [RadiologyController::class, 'callNext'])->name('queue.call-next');
    Route::post('/queue/{entry}/call', [RadiologyController::class, 'call'])->name('queue.call');
    Route::post('/queue/{entry}/recall', [RadiologyController::class, 'recall'])->name('queue.recall');
    Route::post('/queue/{entry}/skip', [RadiologyController::class, 'skip'])->name('queue.skip');
    Route::get('/orders/{order}', [RadiologyController::class, 'show'])->name('show');
    Route::post('/orders/{order}/schedule', [RadiologyController::class, 'schedule'])->name('schedule');
    Route::post('/orders/{order}/start', [RadiologyController::class, 'start'])->name('start');
    Route::post('/orders/{order}/upload', [RadiologyController::class, 'upload'])->name('upload');
    Route::post('/orders/{order}/ready', [RadiologyController::class, 'ready'])->name('ready');
    Route::post('/orders/{order}/cancel', [RadiologyController::class, 'cancel'])->name('cancel');
});

// Gambar dan cetak hasil: radiografer atau dokter pengirim (dicek di controller).
Route::middleware('auth')->prefix('radiology')->name('radiology.')->group(function () {
    Route::get('/orders/{order}/images/{i}', [RadiologyController::class, 'image'])->whereNumber('i')->name('image');
    Route::get('/orders/{order}/print', [RadiologyController::class, 'print'])->name('print');
});
