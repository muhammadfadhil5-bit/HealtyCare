<?php

use App\Modules\Procurement\Http\ProcurementController as P;
use Illuminate\Support\Facades\Route;

// Spec Purchasing §7. Hanya cloud: modul Procurement tidak aktif di server outlet (skenario 13).
Route::middleware(['auth', 'can:procurement.view'])->prefix('procurement')->name('procurement.')->group(function () {
    Route::get('/', [P::class, 'home'])->name('index');
    Route::get('/po', [P::class, 'orders'])->name('po.index');
    Route::get('/po/baru', [P::class, 'create'])->name('po.create');
    Route::post('/po', [P::class, 'store'])->name('po.store');
    Route::get('/po/{id}', [P::class, 'show'])->name('po.show');
    Route::get('/po/{id}/cetak', [P::class, 'print'])->name('po.print');
    Route::post('/po/{id}/baris/{line}', [P::class, 'updateLine'])->name('po.line');
    Route::post('/po/{id}/ajukan', [P::class, 'submit'])->name('po.submit');
    Route::post('/po/{id}/putuskan', [P::class, 'decide'])->name('po.decide');
    Route::post('/po/{id}/kirim', [P::class, 'send'])->name('po.send');
    Route::post('/po/{id}/batal', [P::class, 'cancel'])->name('po.cancel');
    Route::get('/pr', [P::class, 'requests'])->name('pr.index');
    Route::post('/pr/{id}/tolak', [P::class, 'rejectRequest'])->name('pr.reject');
    Route::get('/saran', [P::class, 'suggestions'])->name('suggest');
    Route::post('/saran', [P::class, 'runSuggestions'])->name('suggest.run');
    Route::get('/retur', [P::class, 'returns'])->name('returns');
    Route::post('/retur/{id}/lanjut', [P::class, 'advanceReturn'])->name('returns.next');
    Route::get('/evaluasi', [P::class, 'evaluation'])->name('evaluation');
});

// Gudang Pusat dan GA mengajukan permintaan pembelian dan melihat statusnya.
Route::middleware(['auth', 'can:procurement.request'])->prefix('procurement')->name('procurement.')->group(function () {
    Route::get('/permintaan', [P::class, 'myRequests'])->name('pr.mine');
    Route::post('/permintaan', [P::class, 'storeRequest'])->name('pr.store');
});
