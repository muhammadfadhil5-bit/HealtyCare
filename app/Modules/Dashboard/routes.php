<?php

use App\Modules\Dashboard\Http\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/dashboard', DashboardController::class)->name('dashboard');
Route::middleware('auth')->prefix('dashboard/owner')->name('dashboard.owner.')->group(function () {
    Route::get('/keuangan', [\App\Modules\Dashboard\Http\OwnerDashboardController::class, 'finance'])->name('finance');
    Route::get('/ekspor/{format}', [\App\Modules\Dashboard\Http\OwnerDashboardController::class, 'export'])->name('export');
});
// Spec Integrasi §7: Tugas Saya — semua serah terima yang menunggu user ini (cloud).
Route::middleware(['auth', 'can:tasks.view'])->get('/tugas-saya', function () {
    \App\Core\Integration\Handoffs::refresh();

    return view('dashboard::tasks', ['rows' => \App\Core\Integration\Handoffs::forUser(request()->user())]);
})->name('tasks.index');

// Spec Sinkronisasi §14 (C09): Monitoring Sinkronisasi — IT semua outlet, Admin Outlet outletnya; konflik untuk IT saja.
Route::middleware(['auth', 'can:sync.monitor'])->get('/monitoring-sinkronisasi', function () {
    $user = request()->user();
    if (config('erp.mode') === 'local') {
        return view('dashboard::sync-monitor', ['local' => \App\Core\Sync\Outbox::stats(), 'status' => app(\App\Core\Sync\ConnectionStatus::class)->forSidebar(),
            'problems' => \Illuminate\Support\Facades\DB::table('sync_outbox')->whereIn('status', ['stuck', 'pending'])->whereNotNull('last_error')->orderBy('id')->limit(50)->get(),
            'rows' => collect(), 'conflicts' => collect()]);
    }
    $scope = $user->role === 'outlet_admin' ? $user->outlet_id : null;

    return view('dashboard::sync-monitor', ['local' => null, 'rows' => \App\Core\Sync\SyncMonitor::rows($scope),
        'conflicts' => $user->can('sync.conflicts') && $user->role !== 'outlet_admin' ? \Illuminate\Support\Facades\DB::table('sync_conflicts')->orderByDesc('id')->limit(50)->get() : collect(),
        'problems' => \Illuminate\Support\Facades\DB::table('sync_inbox')->whereIn('status', ['deferred', 'failed'])->when($scope, fn ($q) => $q->where('outlet_id', $scope))->orderBy('created_at')->limit(50)->get(),
        'names' => \Illuminate\Support\Facades\DB::table('outlets')->pluck('name', 'id')]);
})->name('sync.monitor');
