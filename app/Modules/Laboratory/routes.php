<?php

use App\Modules\Laboratory\Http\LabController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:lab.view'])->prefix('lab')->name('lab.')->group(function () {
    Route::get('/', [LabController::class, 'index'])->name('index');
    Route::post('/queue/call-next', [LabController::class, 'callNext'])->name('queue.call-next');
    Route::post('/queue/{entry}/call', [LabController::class, 'call'])->name('queue.call');
    Route::post('/queue/{entry}/recall', [LabController::class, 'recall'])->name('queue.recall');
    Route::post('/queue/{entry}/skip', [LabController::class, 'skip'])->name('queue.skip');
    Route::post('/device-results', [LabController::class, 'device'])->name('device');
    Route::get('/visits/{visit}', [LabController::class, 'show'])->name('show');
    Route::post('/visits/{visit}/sample', [LabController::class, 'sample'])->name('sample');
    Route::post('/visits/{visit}/reject', [LabController::class, 'reject'])->name('reject');
    Route::post('/visits/{visit}/results', [LabController::class, 'results'])->name('results');
    Route::post('/visits/{visit}/validate', [LabController::class, 'validateResults'])->name('validate');
    Route::post('/visits/{visit}/cancel', [LabController::class, 'cancel'])->name('cancel');
    Route::get('/visits/{visit}/label', [LabController::class, 'label'])->name('label');
    Route::get('/visits/{visit}/print', [LabController::class, 'print'])->name('print');
    Route::post('/orders/{order}/correct', [LabController::class, 'correct'])->name('correct');
});
