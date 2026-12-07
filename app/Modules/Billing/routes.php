<?php

use App\Modules\Billing\Http\BillingController;
use App\Modules\Billing\Http\CashierController;
use App\Modules\Billing\Http\DepositController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:billing.view'])->prefix('billing')->name('billing.')->group(function () {
    // Spec Kasir dan Split Bill
    Route::get('/', [CashierController::class, 'index'])->name('index');
    Route::get('/shift', [CashierController::class, 'shift'])->name('shift');
    Route::post('/shift/open', [CashierController::class, 'openShift'])->name('shift.open');
    Route::post('/shift/close', [CashierController::class, 'closeShift'])->name('shift.close');
    Route::get('/history', [CashierController::class, 'history'])->name('history');
    Route::get('/invoices/{invoice}', [CashierController::class, 'show'])->name('show');
    Route::get('/invoices/{invoice}/receipt', [CashierController::class, 'receipt'])->name('receipt');
    Route::post('/invoices/{invoice}/accept', [CashierController::class, 'accept'])->name('accept');
    // Spec Rawat Inap 7 & 12: deposit dan settlement.
    Route::get('/deposit-ranap', [CashierController::class, 'deposits'])->name('inpatient_deposits');
    Route::post('/invoices/{invoice}/deposit', [CashierController::class, 'deposit'])->name('deposit');
    Route::post('/admissions/{admission}/settlement', [CashierController::class, 'settle'])->name('settle');
    Route::post('/invoices/{invoice}/requests/{type}', [CashierController::class, 'request'])->whereIn('type', ['discount', 'void', 'refund', 'deferred'])->name('request');
    Route::post('/rx/{dispensing}/{line}/substitute', [CashierController::class, 'rxSubstitute'])->whereNumber('line')->name('rx.substitute');
    Route::post('/rx/{dispensing}/{line}/consult', [CashierController::class, 'rxConsult'])->whereNumber('line')->name('rx.consult');
    Route::post('/rx/{dispensing}/{line}/return', [CashierController::class, 'rxReturn'])->whereNumber('line')->name('rx.return');
    Route::post('/items/{item}/substitute', [CashierController::class, 'substitute'])->name('substitute');
    Route::get('/approvals', [CashierController::class, 'approvals'])->middleware('can:billing.void')->name('approvals');
    Route::post('/approvals/{billingRequest}', [CashierController::class, 'decide'])->middleware('can:billing.void')->name('decide');

    // Lama: dipakai rawat inap / admin
    Route::post('/invoices/{invoice}/items', [BillingController::class, 'addItem'])->name('items.add');
    Route::post('/invoices/{invoice}/reopen', [BillingController::class, 'reopen'])->name('reopen');
    Route::post('/invoices/{invoice}/void', [BillingController::class, 'void'])->name('void');

    Route::get('/deposits', [DepositController::class, 'index'])->name('deposits');
    Route::post('/deposits', [DepositController::class, 'store'])->name('deposits.store');
});
