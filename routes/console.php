<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Server lokal: dorong antrian sinkronisasi tiap menit (aman saat offline)
if (config('erp.mode') === 'local') {
    Schedule::command('erp:sync-push')->everyMinute()->withoutOverlapping();
    // Spec Sinkronisasi §12: cadangan HTTP tiap 1 menit (daemon erp:sync-daemon dijalankan supervisor/Task Scheduler)
    Schedule::command('erp:sync-pull')->everyMinute()->withoutOverlapping();
    Schedule::command('erp:accrue-rooms')->dailyAt('00:30');
}

// Cloud: jurnal otomatis dari data yang sudah tersinkron
if (config('erp.mode') === 'cloud') {
    Schedule::command('erp:auto-journal')->everyTenMinutes()->withoutOverlapping();
    Schedule::call(fn () => \App\Core\Sync\ChangeLog::capture())->everyMinute()->name('sync-change-capture')->withoutOverlapping();
    Schedule::command('erp:depreciate '.now()->subMonth()->format('Y-m'))->monthlyOn(1, '02:00');
}

Schedule::command('erp:backup')->dailyAt('01:15');
Schedule::command('erp:expire-bookings')->everyMinute()->withoutOverlapping();

// Spec HR: akun pegawai keluar dinonaktifkan saat tanggal keluar tiba; pengingat STR/SIP/izin 90/60/30 hari.
Artisan::command('hr:daily', function () {
    $this->info(\App\Core\Hr\HrService::processExits().' akun dinonaktifkan · '.\App\Core\Hr\HrService::sendLicenseReminders().' pengingat izin.');
})->purpose('Proses harian SDM');
Schedule::command('hr:daily')->dailyAt('00:10');

// Spec Purchasing PT-6: saran pengadaan dijalankan tiap malam menjadi draf PO (juga bisa dari layar Saran Pengadaan).
Artisan::command('procurement:suggest', function () {
    $this->info(\App\Core\Procurement\ProcurementService::runSuggestions().' draf PO dibuat.');
})->purpose('Saran pengadaan → draf PO');
if (config('erp.mode') === 'cloud') {
    Schedule::command('procurement:suggest')->dailyAt('01:30');
}

// Spec Integrasi §5.1, §6 (PT-5): serah terima diperbarui & rekonsiliasi dihitung tiap hari (juga saat tutup buku).
Artisan::command('integration:daily', function () {
    \App\Core\Integration\Handoffs::refresh();
    \App\Core\Integration\IntegrationService::reconcile(now()->format('Y-m'));
    \App\Core\Integration\IntegrationService::reconcile(now()->subMonth()->format('Y-m'));
    $this->info('Serah terima & rekonsiliasi diperbarui.');
})->purpose('Serah terima & rekonsiliasi harian');
if (config('erp.mode') === 'cloud') {
    Schedule::command('integration:daily')->dailyAt('02:30');
}
