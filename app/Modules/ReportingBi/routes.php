<?php

use App\Modules\ReportingBi\Http\BiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:bi.view'])->group(function () {
    Route::get('/bi', BiController::class)->name('bi.index');
    Route::get('/bi/export', [BiController::class, 'export'])->name('bi.export');
});
