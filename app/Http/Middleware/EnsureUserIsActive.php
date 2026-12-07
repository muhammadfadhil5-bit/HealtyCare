<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Pengguna yang dinonaktifkan langsung terkeluar (pengguna tidak dihapus, hanya dinonaktifkan). */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check() && Auth::user()->is_active !== false && \App\Core\Hr\HrService::hasExited(Auth::user())) {
            \App\Core\Hr\HrService::processExits();
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Akun Anda sudah tidak aktif.']);
        }
        if (Auth::check() && Auth::user()->is_active === false) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'Akun dinonaktifkan. Hubungi administrator.']);
        }

        return $next($request);
    }
}
