<?php

use App\Modules\Pharmacy\Http\PharmacyController;
use Illuminate\Support\Facades\Route;

// Spec Farmasi Klinik: farmasi menyiapkan & menyerahkan; validasi/penggantian obat ada di kasir (billing.rx.*).
Route::middleware(['auth', 'can:pharmacy.view'])->prefix('pharmacy')->name('pharmacy.')->group(function () {
    Route::get('/', [PharmacyController::class, 'index'])->name('index');
    Route::get('/stok', [PharmacyController::class, 'stock'])->name('stock');
    Route::get('/stok/{item}/kartu', [PharmacyController::class, 'card'])->name('card');
    Route::post('/stok/isi-ruangan', [PharmacyController::class, 'fillWard'])->name('ward');
    Route::get('/permintaan', [PharmacyController::class, 'requests'])->name('requests');
    Route::post('/permintaan/{pharmacyRequest}/kirim', [PharmacyController::class, 'send'])->name('requests.send');
    Route::post('/penerimaan', [PharmacyController::class, 'receive'])->name('receive');
    Route::get('/resep/{dispensing}', [PharmacyController::class, 'show'])->name('show');
    Route::post('/resep/{dispensing}/siapkan', [PharmacyController::class, 'start'])->name('start');
    Route::post('/resep/{dispensing}/selesai', [PharmacyController::class, 'finish'])->name('finish');
    Route::get('/resep/{dispensing}/etiket', [PharmacyController::class, 'labels'])->name('labels');
    Route::post('/resep/{dispensing}/serahkan', [PharmacyController::class, 'handOver'])->name('handover');
});
