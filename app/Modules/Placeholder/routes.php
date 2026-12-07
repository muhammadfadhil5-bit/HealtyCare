<?php

use App\Core\Outlet\ModuleResolver;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/m/{module}', function (string $module, ModuleResolver $r) {
    abort_unless($r->isEnabled($module) && config("erp.module_catalog.$module"), 404);
    // Menu poli khusus (KIA, Kecantikan) memakai aturan yang sama dengan sidebar: izin role + jadwal praktik + layanan.
    $cfg = config("erp.module_catalog.$module");
    $policy = app(\App\Core\Outlet\DoctorMenuPolicy::class);
    abort_if(! empty($cfg['permission']) && request()->user()->cannot($cfg['permission']), 403, 'Anda tidak memiliki akses ke halaman ini.');
    if (! $policy->allows(request()->user(), $module)) {
        \App\Core\Outlet\DoctorMenuPolicy::logDenied(request()->user(), $module, request()->fullUrl());
        abort(403, 'Menu ini tidak tersedia untuk Anda hari ini.');
    }

    return view('placeholder::show', ['module' => $module, 'cfg' => config("erp.module_catalog.$module"), 'entities' => \App\Core\Entities\EntityRegistry::forModule($module)]);
})->name('placeholder');

// Spec Role Manajemen 11: di cloud tidak ada RME/data pasien. Membuka URL-nya = 403 (+ log audit lewat handler), bukan 404.
if (config('erp.mode') === 'cloud') {
    Route::middleware('auth')->any('/{area}/{rest?}', fn () => abort(403))->where(['area' => 'emr|patients|visits|consultations', 'rest' => '.*']);
}
