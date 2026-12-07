<?php

use App\Modules\Inpatient\Http\InpatientController;
use Illuminate\Support\Facades\Route;

// Spec Rawat Inap (K14). Hak per aksi dicek di controller (perawat rawat inap / dokter / pendaftaran).
Route::middleware(['auth', 'can:inpatient.view'])->prefix('inpatient')->name('inpatient.')->group(function () {
    Route::get('/', [InpatientController::class, 'index'])->name('index');
    Route::get('/permintaan', [InpatientController::class, 'requests'])->name('requests');
    Route::post('/permintaan/{roomRequest}/terima', [InpatientController::class, 'accept'])->name('requests.accept');
    Route::post('/permintaan/{roomRequest}/tolak', [InpatientController::class, 'reject'])->name('requests.reject');
    Route::post('/permintaan/{roomRequest}/check-in', [InpatientController::class, 'checkIn'])->name('requests.checkin');
    Route::get('/kamar', [InpatientController::class, 'rooms'])->name('rooms');
    Route::post('/kamar/kelas', [InpatientController::class, 'saveClasses'])->name('classes.save');
    Route::get('/jadwal-obat', [InpatientController::class, 'meds'])->name('meds');
    Route::get('/stok-ruangan', [InpatientController::class, 'stock'])->name('stock');
    Route::post('/stok-ruangan', [InpatientController::class, 'requestRefill'])->name('stock.request');
    Route::post('/stok-ruangan/{wardStockRequest}/terima', [InpatientController::class, 'receiveRefill'])->name('stock.receive');
    Route::get('/reservasi', [InpatientController::class, 'reservations'])->name('reservations');
    // Kalender okupansi & indikator BOR/ALOS [tambahan].
    Route::get('/kalender', [InpatientController::class, 'calendar'])->name('calendar');
    Route::get('/laporan', [InpatientController::class, 'report'])->name('report');
    Route::post('/reservasi', [InpatientController::class, 'reserve'])->name('reserve');
    Route::get('/{admission}', [InpatientController::class, 'show'])->name('show');
    Route::post('/{admission}/catatan', [InpatientController::class, 'note'])->name('note');
    Route::post('/{admission}/obat', [InpatientController::class, 'orderMed'])->name('med.order');
    Route::post('/obat/{medOrder}/hentikan', [InpatientController::class, 'stopMed'])->name('med.stop');
    Route::post('/{admission}/pemberian', [InpatientController::class, 'give'])->name('med.give');
    Route::post('/{admission}/tindakan', [InpatientController::class, 'procedure'])->name('procedure');
    Route::post('/{admission}/layanan', [InpatientController::class, 'extra'])->name('extra');
    Route::post('/{admission}/penunjang', [InpatientController::class, 'support'])->name('support');
    Route::post('/{admission}/pindah', [InpatientController::class, 'transfer'])->name('transfer');
    Route::post('/{admission}/izin-pulang', [InpatientController::class, 'discharge'])->name('discharge');
    Route::post('/{admission}/check-out', [InpatientController::class, 'checkOut'])->name('checkout');
});

// Farmasi/gudang outlet mengirim isi ulang stok ruangan (K20).
Route::middleware(['auth', 'can:pharmacy.view'])->post('/inpatient/stok-ruangan/{wardStockRequest}/kirim', [InpatientController::class, 'sendRefill'])->name('inpatient.stock.send');
Route::middleware(['auth', 'can:pharmacy.view'])->get('/inpatient-refill', [InpatientController::class, 'refills'])->name('inpatient.refills');
