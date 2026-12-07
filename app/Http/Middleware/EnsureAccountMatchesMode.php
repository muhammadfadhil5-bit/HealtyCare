<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Sesi yang dibuka di mode server lain (mis. login di mode lokal, lalu mode diganti ke cloud) langsung dikeluarkan. */
class EnsureAccountMatchesMode
{
    public function handle(Request $request, Closure $next)
    {
        $loginMode = $request->hasSession() ? $request->session()->get('login_mode') : null;
        if ($request->user() && $loginMode && $loginMode !== config('erp.mode')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Mode server berganti ke '.(config('erp.mode') === 'cloud' ? 'Cloud' : 'Lokal').'. Silakan masuk dengan akun yang sesuai.']);
        }

        return $next($request);
    }
}
