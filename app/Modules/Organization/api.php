<?php

use App\Modules\Organization\Http\OutletActivationController;
use App\Modules\Organization\Http\SyncController;
use Illuminate\Support\Facades\Route;

Route::post('/outlet/activate', OutletActivationController::class);
Route::post('/sync/push', [SyncController::class, 'push']);
Route::get('/sync/pull', [SyncController::class, 'pull']);
Route::get('/sync/ping', [SyncController::class, 'ping']);
Route::post('/sync/ws-auth', [SyncController::class, 'wsAuth']);
Route::post('/sync/chunk', [SyncController::class, 'chunk']);
Route::get('/sync/file-status', [SyncController::class, 'fileStatus']);
Route::get('/sync/recover', [SyncController::class, 'recover']);
Route::get('/sync/duplicates', [SyncController::class, 'duplicates']);
Route::post('/sync/duplicates/{id}', [SyncController::class, 'decideDuplicate']);
Route::get('/patients/lookup', [SyncController::class, 'patientLookup']);
