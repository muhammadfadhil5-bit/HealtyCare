<?php

use App\Modules\Emr\Http\ConsultationController;
use App\Modules\Emr\Http\DoctorQueueController;
use App\Modules\Emr\Http\ReadingController;
use App\Modules\Emr\Http\RecordController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can:emr.view'])->prefix('emr')->name('emr.')->group(function () {
    Route::get('/', [ConsultationController::class, 'index'])->name('index');
    // Antrian Dokter: Panggil / Panggil Ulang / Lewati (tampil dan bersuara di Layar Antrian).
    Route::post('/queue/call-next', [DoctorQueueController::class, 'callNext'])->name('queue.call-next');
    Route::post('/queue/{entry}/call', [DoctorQueueController::class, 'call'])->name('queue.call');
    Route::post('/queue/{entry}/recall', [DoctorQueueController::class, 'recall'])->name('queue.recall');
    Route::post('/queue/{entry}/skip', [DoctorQueueController::class, 'skip'])->name('queue.skip');
    Route::get('/exams', [ConsultationController::class, 'exams'])->name('exams');
    Route::get('/readings/{order}', [ReadingController::class, 'show'])->name('readings.show');
    Route::post('/readings/{order}', [ReadingController::class, 'store'])->name('readings.store');
    Route::post('/readings/{order}/correct', [ReadingController::class, 'correct'])->name('readings.correct');
    Route::get('/visits/{visit}', [ConsultationController::class, 'show'])->name('show');
    Route::put('/visits/{visit}', [ConsultationController::class, 'save'])->name('save');
    Route::get('/visits/{visit}/print/resep', [ConsultationController::class, 'printRx'])->name('print.rx');
    Route::get('/visits/{visit}/print/surat-sakit', [ConsultationController::class, 'printSick'])->name('print.sick');
    Route::post('/visits/{visit}/addendum', [ConsultationController::class, 'addendum'])->name('addendum');
    Route::put('/visits/{visit}/finalize', [ConsultationController::class, 'finalize'])->name('finalize');
});

// Rekam Medis (Spec Rekam Medis). Akses dicek di controller supaya role lain tercatat emr_access_denied.
Route::middleware('auth')->prefix('emr/records')->name('emr.records')->group(function () {
    Route::get('/', [RecordController::class, 'index']);
    Route::get('/patients/{patient}', [RecordController::class, 'patient'])->name('.patient');
    Route::post('/patients/{patient}/cross-branch', [RecordController::class, 'crossBranch'])->name('.cross-branch');
    Route::post('/patients/{patient}/documents', [RecordController::class, 'upload'])->name('.upload');
    Route::get('/documents/{document}', [RecordController::class, 'document'])->name('.document');
    Route::get('/visits/{visit}', [RecordController::class, 'visit'])->name('.visit');
    Route::match(['get', 'post'], '/visits/{visit}/resume', [RecordController::class, 'resume'])->name('.resume');
});
