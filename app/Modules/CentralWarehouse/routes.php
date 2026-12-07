<?php

use App\Modules\CentralWarehouse\Http\WarehouseController as W;
use Illuminate\Support\Facades\Route;

// Spec Gudang Pusat §7–8. Barang supplier hanya masuk lewat PO (route terima tanpa PO dihapus, Spec Purchasing K5).
Route::middleware(['auth', 'can:warehouse.view'])->prefix('warehouse')->name('warehouse.')->group(function () {
    Route::get('/', [W::class, 'index'])->name('index');
    Route::get('/stok', [W::class, 'stock'])->name('stock');
    Route::get('/stok-gabungan', [W::class, 'combined'])->name('combined');
    Route::get('/penerimaan', [W::class, 'receipts'])->name('receipts');
    Route::get('/permintaan', [W::class, 'requests'])->name('requests');
    Route::get('/distribusi', [W::class, 'distributions'])->name('distributions');
    Route::get('/distribusi/{no}/cetak', [W::class, 'print'])->name('print');
    Route::get('/transfer', [W::class, 'transfers'])->name('transfers');
    Route::get('/retur', [W::class, 'returns'])->name('returns');
    Route::get('/opname', [W::class, 'opname'])->name('opname');
    Route::get('/pemusnahan', [W::class, 'disposals'])->name('disposals');
    Route::get('/penyesuaian', [W::class, 'adjustments'])->name('adjustments');
    Route::get('/po/{id}', [W::class, 'po'])->name('po');

    Route::middleware('can:warehouse.manage')->group(function () {
        Route::post('/distribute', [W::class, 'distribute'])->name('distribute');
        Route::post('/requests/{id}/fulfill', [W::class, 'fulfill'])->name('requests.fulfill');
        Route::post('/requests/{id}/reject', [W::class, 'rejectRequest'])->name('requests.reject');
        Route::post('/distribusi/{no}/kirim', [W::class, 'ship'])->name('ship');
        Route::post('/distribusi/{no}/batal', [W::class, 'cancel'])->name('cancel');
        Route::post('/distribusi/{id}/selisih', [W::class, 'resolve'])->name('resolve');
        Route::post('/transfer', [W::class, 'storeTransfer'])->name('transfers.store');
        Route::post('/transfer/{id}/lanjut', [W::class, 'advanceTransfer'])->name('transfers.advance');
        Route::post('/po/{id}/receive', [W::class, 'receivePo'])->name('po.receive');
        Route::post('/returns/{id}/accept', [W::class, 'acceptReturn'])->name('returns.accept');
        Route::post('/returns/{id}/decide', [W::class, 'decideReturn'])->name('returns.decide');
        Route::post('/pemusnahan', [W::class, 'storeDisposal'])->name('disposals.store');
        Route::post('/pemusnahan/{id}/selesai', [W::class, 'completeDisposal'])->name('disposals.complete');
        Route::post('/penyesuaian', [W::class, 'storeAdjustment'])->name('adjustments.store');
    });
    Route::post('/retur-supplier', [W::class, 'requestSupplierReturn'])->middleware('can:supplier.return.request')->name('supplier-returns.store');
    Route::post('/transfer/{id}/putuskan', [W::class, 'decideTransfer'])->middleware('can:warehouse.transfer.approve')->name('transfers.decide');
    Route::post('/opname/mulai', [W::class, 'startOpname'])->middleware('can:warehouse.opname')->name('opname.start');
    Route::post('/opname/{id}/hitung', [W::class, 'countOpname'])->middleware('can:warehouse.opname')->name('opname.count');
    Route::post('/opname/{id}/putuskan', [W::class, 'decideOpname'])->middleware('can:warehouse.opname.approve')->name('opname.decide');
    Route::post('/pemusnahan/{id}/putuskan', [W::class, 'decideDisposal'])->middleware('can:warehouse.disposal.approve')->name('disposals.decide');
    Route::post('/penyesuaian/{id}/putuskan', [W::class, 'decideAdjustment'])->middleware('can:warehouse.adjust.approve')->name('adjustments.decide');
});
