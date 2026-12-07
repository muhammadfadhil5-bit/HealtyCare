<?php

use Illuminate\Support\Facades\Schedule;

// Server lokal: dorong antrian sinkronisasi tiap menit (aman saat offline)
if (config('erp.mode') === 'local') {
    Schedule::command('erp:sync-push')->everyMinute()->withoutOverlapping();
    Schedule::command('erp:sync-pull')->everyFiveMinutes()->withoutOverlapping();
    Schedule::command('erp:accrue-rooms')->dailyAt('00:30');
}

// Cloud: jurnal otomatis dari data yang sudah tersinkron
if (config('erp.mode') === 'cloud') {
    Schedule::command('erp:auto-journal')->everyTenMinutes()->withoutOverlapping();
    Schedule::command('erp:depreciate '.now()->subMonth()->format('Y-m'))->monthlyOn(1, '02:00');
}

Schedule::command('erp:backup')->dailyAt('01:15');
Schedule::command('erp:expire-bookings')->everyMinute()->withoutOverlapping();
