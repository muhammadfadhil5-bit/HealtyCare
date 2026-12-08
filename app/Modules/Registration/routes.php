<?php

use App\Modules\Registration\Http\PatientController;
use App\Modules\Registration\Http\QueueScreenController;
use App\Modules\Registration\Http\ReferralController;
use App\Modules\Registration\Http\TriageController;
use App\Modules\Registration\Http\VisitController;
use Illuminate\Support\Facades\Route;

// Layar antrian: pendaftaran dan perawat triase (cek hak akses di controller).
Route::middleware('auth')->group(function () {
    Route::get('/visits/{visit}/back-referral-scan', [ReferralController::class, 'backScan'])->name('referrals.back-scan');
    Route::get('/queue/screen', [QueueScreenController::class, 'show'])->name('queue.screen');
    Route::get('/queue/screen/data', [QueueScreenController::class, 'data'])->name('queue.screen.data');
});

// Spec Rujukan PT-3: QR verifikasi surat rujukan, publik dan minimal.
Route::get('/v/rujukan/{token}', [ReferralController::class, 'verify'])->name('referrals.verify');

Route::middleware(['auth', 'can:registration.view'])->group(function () {
    // Spec Rujukan: Rujukan Siap Diambil di pendaftaran.
    Route::get('/referrals', [ReferralController::class, 'index'])->name('referrals.index');
    Route::post('/referrals/{referral}/handover', [ReferralController::class, 'handOver'])->name('referrals.handover');
    Route::post('/referrals/{referral}/copy', [ReferralController::class, 'copy'])->name('referrals.copy');
    Route::get('/referrals/{referral}/print', [ReferralController::class, 'print'])->name('referrals.print');
    Route::post('/referrals/{referral}/bpjs', [ReferralController::class, 'bpjs'])->name('referrals.bpjs');
    Route::post('/referrals/{referral}/register', [ReferralController::class, 'registerInternal'])->name('referrals.register');

    Route::get('/patients-duplicates', [\App\Modules\Registration\Http\DuplicateController::class, 'index'])->name('patients.duplicates');
    Route::post('/patients-duplicates/{id}', [\App\Modules\Registration\Http\DuplicateController::class, 'decide'])->name('patients.duplicates.decide');
    Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
    Route::get('/patients/create', [PatientController::class, 'create'])->name('patients.create');
    Route::post('/patients', [PatientController::class, 'store'])->name('patients.store');
    Route::get('/patients/{patient}', [PatientController::class, 'show'])->name('patients.show');
    Route::get('/patients/{patient}/edit', [PatientController::class, 'edit'])->name('patients.edit');
    Route::put('/patients/{patient}', [PatientController::class, 'update'])->name('patients.update');
    Route::post('/patients/{patient}/toggle', [PatientController::class, 'toggle'])->name('patients.toggle');
    Route::post('/patients/{patient}/payers', [PatientController::class, 'addPayer'])->name('patients.payers.add');
    Route::post('/payers/{payer}/toggle', [PatientController::class, 'togglePayer'])->name('patients.payers.toggle');

    Route::post('/patients/{patient}/visits', [VisitController::class, 'store'])->name('visits.store');
    Route::get('/queue', [VisitController::class, 'queue'])->name('queue.index');
    Route::post('/visits/{visit}/cancel', [VisitController::class, 'cancel'])->name('visits.cancel');
    Route::post('/visits/{visit}/no-show', [VisitController::class, 'noShow'])->name('visits.noshow');
    Route::get('/visits/{visit}', [VisitController::class, 'show'])->name('visits.show');
    Route::get('/visits/{visit}/ticket', [VisitController::class, 'ticket'])->name('visits.ticket');
    Route::post('/visits/{visit}/payer-verification', [VisitController::class, 'payerVerification'])->name('visits.payer.verify');
    Route::post('/visits/{visit}/switch-payer', [VisitController::class, 'switchPayer'])->name('visits.payer.switch');
    Route::post('/payer-check', [VisitController::class, 'payerCheck'])->name('payer.check');
});

// K03/K06: Antrian Triase. Petugas pendaftaran dan dokter tidak memanggil dari antrian triase.
Route::middleware(['auth', 'can:triage.view'])->prefix('triage')->name('triage.')->group(function () {
    Route::get('/', [TriageController::class, 'index'])->name('index');
    Route::post('/call-next', [TriageController::class, 'callNext'])->name('call-next');
    Route::post('/{entry}/call', [TriageController::class, 'call'])->name('call');
    Route::post('/{entry}/recall', [TriageController::class, 'recall'])->name('recall');
    Route::post('/{entry}/skip', [TriageController::class, 'skip'])->name('skip');
    Route::post('/{entry}/start', [TriageController::class, 'start'])->name('start');
    Route::get('/{entry}', [TriageController::class, 'form'])->name('form');
    Route::post('/{entry}/finish', [TriageController::class, 'finish'])->name('finish');
});
