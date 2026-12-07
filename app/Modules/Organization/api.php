<?php

use App\Modules\Organization\Http\OutletActivationController;
use App\Modules\Organization\Http\SyncController;
use Illuminate\Support\Facades\Route;

Route::post('/outlet/activate', OutletActivationController::class);
Route::post('/sync/push', [SyncController::class, 'push']);
Route::get('/sync/pull', [SyncController::class, 'pull']);
Route::get('/sync/ping', [SyncController::class, 'ping']);
Route::get('/patients/lookup', [SyncController::class, 'patientLookup']);
