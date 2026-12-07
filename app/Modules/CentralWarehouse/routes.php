<?php

use App\Modules\CentralWarehouse\Http\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:warehouse.view'])->prefix('warehouse')->name('warehouse.')->group(function () {
    Route::get('/', [WarehouseController::class, 'index'])->name('index');
    // Spec Purchasing K5: barang supplier hanya masuk lewat PO (route terima tanpa PO dihapus).
    Route::post('/distribute', [WarehouseController::class, 'distribute'])->middleware('can:warehouse.manage')->name('distribute');
    Route::post('/requests/{id}/fulfill', [WarehouseController::class, 'fulfill'])->middleware('can:warehouse.manage')->name('requests.fulfill');
    Route::get('/po/{id}', [WarehouseController::class, 'po'])->name('po');
    Route::post('/po/{id}/receive', [WarehouseController::class, 'receivePo'])->middleware('can:warehouse.manage')->name('po.receive');
    Route::post('/retur-supplier', [WarehouseController::class, 'requestSupplierReturn'])->middleware('can:supplier.return.request')->name('supplier-returns.store');
    Route::post('/returns/{id}/accept', [WarehouseController::class, 'acceptReturn'])->middleware('can:warehouse.manage')->name('returns.accept');
});
