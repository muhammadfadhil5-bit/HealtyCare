<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Spec Role Manajemen 13: akun manajemen tanpa 2FA aktif diarahkan ke halaman setup 2FA sebelum bisa membuka menu. */
class RequireManagementTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && config('erp.management_2fa') && $u->isManagement() && ! $u->two_factor_enabled
            && ! $request->routeIs('2fa.*', 'logout', 'account.password.*')) {
            return redirect()->route('2fa.setup')->with('status', 'Aktifkan verifikasi dua langkah dulu. Wajib untuk akun manajemen.');
        }

        return $next($request);
    }
}
