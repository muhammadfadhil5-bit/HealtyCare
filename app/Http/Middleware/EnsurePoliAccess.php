<?php

namespace App\Http\Middleware;

use App\Core\Outlet\DoctorMenuPolicy;
use Closure;
use Illuminate\Http\Request;

/** Penjaga rute menu poli khusus: aturan sama dengan sidebar (DoctorMenuPolicy). Ditolak = 403 + log C37. */
class EnsurePoliAccess
{
    public function handle(Request $request, Closure $next, string $module)
    {
        $policy = app(DoctorMenuPolicy::class);
        if (! $policy->allows($request->user(), $module)) {
            DoctorMenuPolicy::logDenied($request->user(), $module, $request->fullUrl());
            abort(403, 'Menu ini tidak tersedia untuk Anda hari ini (tidak ada jadwal praktik di poli ini atau layanan tidak aktif).');
        }

        return $next($request);
    }
}
