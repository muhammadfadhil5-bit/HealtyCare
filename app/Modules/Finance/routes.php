<?php

use App\Modules\Finance\Http\FinanceController as F;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:finance.view'])->prefix('finance')->name('finance.')->group(function () {
    Route::get('/', [F::class, 'index'])->name('index');
    Route::get('/akun', [F::class, 'accountsPage'])->name('accounts');
    Route::post('/akun', [F::class, 'storeAccount'])->name('accounts.store');
    Route::get('/jurnal', [F::class, 'journals'])->name('journals');
    Route::post('/jurnal', [F::class, 'storeJournal'])->name('journals.store');
    Route::post('/auto-journal', [F::class, 'autoJournal'])->name('auto');
    Route::post('/depreciate', [F::class, 'depreciate'])->name('depreciate');
    Route::get('/setoran', [F::class, 'deposits'])->name('deposits');
    Route::post('/setoran/{deposit}/terima', [F::class, 'receiveDeposit'])->name('deposits.receive');
    Route::get('/rekonsiliasi', [F::class, 'bank'])->name('bank');
    Route::post('/rekonsiliasi/unggah', [F::class, 'uploadStatement'])->name('bank.upload');
    Route::post('/rekonsiliasi/{line}/cocokkan', [F::class, 'matchLine'])->name('bank.match');
    Route::get('/piutang', [F::class, 'receivables'])->name('receivables');
    Route::post('/piutang/{id}/lunas', [F::class, 'payReceivable'])->name('receivables.pay');
    Route::post('/piutang/{id}/ditagih', [F::class, 'markBilled'])->name('receivables.billed');
    Route::post('/piutang/{id}/hapus-buku', [F::class, 'writeOff'])->name('receivables.writeoff');
    Route::get('/hutang', [F::class, 'payables'])->name('payables');
    Route::post('/hutang/{id}/bayar', [F::class, 'payPayable'])->name('payables.pay');
    Route::get('/reports', [F::class, 'reports'])->name('reports');
    Route::get('/pajak', [F::class, 'taxPage'])->name('tax');
    Route::get('/pajak/ekspor', [F::class, 'taxExport'])->name('tax.export');
    Route::get('/tutup-buku', [F::class, 'closing'])->name('closing');
    Route::post('/tutup-buku', [F::class, 'close'])->name('closing.close');
    Route::post('/tutup-buku/buka-ulang', [F::class, 'reopen'])->name('closing.reopen');
    Route::get('/persetujuan', [F::class, 'approvals'])->name('approvals');
    Route::post('/persetujuan/{id}', [F::class, 'decide'])->name('approvals.decide');
    Route::get('/doctor-fees', [F::class, 'fees'])->name('fees');
    Route::post('/doctor-fees/pay', [F::class, 'payFees'])->name('fees.pay');
});
