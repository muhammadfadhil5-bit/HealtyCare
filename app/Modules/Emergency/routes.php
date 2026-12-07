<?php

use App\Modules\Emergency\Http\EmergencyController;
use Illuminate\Support\Facades\Route;

// Spec IGD & Observasi (K18). Dokter: hanya yang terjadwal di poli igd hari ini (poli:Emergency, sama dengan sidebar).
Route::middleware(['auth', 'can:igd.view', 'poli:Emergency'])->prefix('igd')->name('igd.')->group(function () {
    Route::get('/', [EmergencyController::class, 'index'])->name('index');
    Route::get('/daftar', [EmergencyController::class, 'create'])->name('create');
    Route::post('/daftar', [EmergencyController::class, 'store'])->name('store');
    Route::get('/pasien/{patient}/gabung', [EmergencyController::class, 'mergeForm'])->name('merge.form');
    Route::post('/pasien/{patient}/gabung', [EmergencyController::class, 'merge'])->name('merge');
    Route::post('/pasien/{patient}/lengkapi', [EmergencyController::class, 'complete'])->name('complete');
    Route::get('/{case}', [EmergencyController::class, 'show'])->name('show');
    Route::post('/{case}/triase', [EmergencyController::class, 'triage'])->name('triage');
    Route::post('/{case}/kategori', [EmergencyController::class, 'category'])->name('category');
    Route::post('/{case}/tangani', [EmergencyController::class, 'handle'])->name('handle');
    Route::post('/{case}/observasi', [EmergencyController::class, 'startObservation'])->name('observe.start');
    Route::post('/{case}/catatan', [EmergencyController::class, 'observe'])->name('observe');
    Route::post('/{case}/disposisi', [EmergencyController::class, 'redispose'])->name('redispose');
    Route::get('/{case}/cetak/{doc}', [EmergencyController::class, 'print'])->name('print');
});
