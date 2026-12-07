<?php

namespace App\Modules\Auth\Http;

use App\Core\Security\Totp;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class LoginController extends Controller
{
    /**
     * Tombol mode (lingkungan pengembangan saja): ganti satu baris ERP_MODE di .env, baris lain tidak disentuh.
     * Salinan sebelumnya disimpan di .env.bak; pengguna yang sedang masuk dikeluarkan.
     */
    public function switchMode(Request $request)
    {
        abort_unless(app()->environment('local'), 404);
        $mode = $request->input('mode');
        abort_unless(in_array($mode, ['cloud', 'local'], true), 422);
        $path = app()->environmentFilePath();
        $env = file_get_contents($path);
        copy($path, $path.'.bak');
        $env = preg_match('/^ERP_MODE=.*$/m', $env)
            ? preg_replace('/^ERP_MODE=.*$/m', 'ERP_MODE='.$mode, $env, 1)
            : rtrim($env, "\r\n").PHP_EOL.'ERP_MODE='.$mode.PHP_EOL;
        file_put_contents($path, $env, LOCK_EX);
        if (app()->configurationIsCached()) {
            \Illuminate\Support\Facades\Artisan::call('config:clear');
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Mode server diganti ke '.($mode === 'cloud' ? 'Cloud' : 'Lokal').'.');
    }

    public function show()
    {
        // Hanya di lingkungan pengembangan lokal: pilih akun demo untuk mengisi nama pengguna dan sandi testing.
        $demo = config('erp.demo_accounts.'.(config('erp.mode') === 'cloud' ? 'cloud' : 'local'), []);
        $demoAccounts = app()->environment('local') && config('erp.demo_login', true)
            ? User::whereIn('email', array_keys($demo))->where('is_active', true)->where('is_locked', false)->get(['name', 'email'])
                ->sortBy(fn ($u) => array_search($u->email, array_keys($demo), true))
                ->map(fn ($u) => ['login' => $u->email, 'name' => $u->name, 'role' => $demo[$u->email]])->values()
            : collect();

        return view('auth::login', ['demoAccounts' => $demoAccounts]);
    }

    public function store(Request $request)
    {
        $cred = $request->validate(['email' => 'required|string|max:255', 'password' => 'required|string']);

        $user = User::where('email', $cred['email'])->orWhere('username', $cred['email'])->first();
        if (! $user || ! Hash::check($cred['password'], $user->password)) {
            if ($user && config('erp.mode') === 'local' && $user->account_type === 'OUTLET') {
                $attempts = min(255, (int) $user->failed_login_attempts + 1);
                $user->forceFill(['failed_login_attempts' => $attempts, 'is_locked' => $attempts >= 5])->save();
            }
            return back()->withErrors(['email' => 'Email atau password salah.'])->onlyInput('email');
        }
        $expectedType = config('erp.mode') === 'local' ? 'OUTLET' : 'MANAJEMEN';
        // Spec HR keputusan 9: pegawai keluar (di cloud maupun lokal, status turun lewat sinkronisasi).
        if (\App\Core\Hr\HrService::hasExited($user) || (! $user->is_active && \Illuminate\Support\Facades\Schema::hasTable('e_employees') && DB::table('e_employees')->where('user_id', (string) $user->id)->where('status', 'keluar')->exists())) {
            \App\Core\Hr\HrService::processExits();

            return back()->withErrors(['email' => 'Akun Anda sudah tidak aktif.'])->onlyInput('email');
        }
        if ($user->pending_activation && $user->account_type === $expectedType) {
            return back()->withErrors(['email' => 'Akun Anda belum diaktifkan. Hubungi IT atau Admin Outlet.'])->onlyInput('email');
        }
        if ($user->account_type !== $expectedType || ! $user->is_active || ($expectedType === 'OUTLET' && $user->is_locked)) {
            if ($user->account_type !== $expectedType) {
                DB::table('audit_logs')->insert(['user_id' => $user->id, 'entity' => 'login', 'entity_id' => (string) $user->id, 'action' => 'platform_mismatch', 'changes' => json_encode(['reason' => 'wrong_platform', 'attempted_mode' => config('erp.mode')]), 'outlet_id' => $user->outlet_id, 'category' => 'security', 'created_at' => now()]);
            }
            return back()->withErrors(['email' => 'Email atau password salah.'])->onlyInput('email');
        }
        if ($expectedType === 'OUTLET') $user->forceFill(['failed_login_attempts' => 0])->save();
        if ($user->must_change_password) {
            Auth::login($user, $request->boolean('remember'));
            $request->session()->regenerate();
            return redirect()->route('account.password.change');
        }
        if ($user->two_factor_enabled) {
            Auth::logout();
            $request->session()->regenerate();
            $request->session()->put('2fa.user', $user->id);
            $request->session()->put('2fa.remember', $request->boolean('remember'));
            return redirect()->route('2fa.challenge');
        }
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function challenge(Request $request)
    {
        abort_unless($request->session()->has('2fa.user'), 404);

        return view('auth::challenge');
    }

    public function verify(Request $request)
    {
        $id = $request->session()->get('2fa.user');
        abort_unless($id, 404);
        $code = $request->validate(['code' => 'required|string|max:10'])['code'];
        $user = User::find($id);

        if (! $user || ! $user->is_active || ! Totp::verify((string) $user->two_factor_secret, $code)) {
            return back()->withErrors(['code' => 'Kode verifikasi salah atau kedaluwarsa.']);
        }
        Auth::login($user, (bool) $request->session()->pull('2fa.remember', false));
        $request->session()->forget('2fa.user');
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function twoFactor(Request $request)
    {
        $user = $request->user();
        $secret = $user->two_factor_enabled ? null : $request->session()->get('2fa.setup', fn () => tap(Totp::generateSecret(), fn ($s) => $request->session()->put('2fa.setup', $s)));

        return view('auth::two-factor', ['enabled' => $user->two_factor_enabled, 'secret' => $secret, 'uri' => $secret ? Totp::uri($secret, $user->email) : null]);
    }

    public function enable(Request $request)
    {
        $secret = $request->session()->get('2fa.setup');
        $code = $request->validate(['code' => 'required|string|max:10'])['code'];
        if (! $secret || ! Totp::verify($secret, $code)) {
            return back()->withErrors(['code' => 'Kode tidak cocok. Pindai ulang dan coba lagi.']);
        }
        $request->user()->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled' => true])->save();
        $request->session()->forget('2fa.setup');

        return redirect()->route('2fa.setup')->with('status', 'Verifikasi dua langkah aktif.');
    }

    public function disable(Request $request)
    {
        $d = $request->validate(['code' => 'required|string|max:10', 'password' => 'required|string']);
        $u = $request->user();
        if ($u->isManagement() && config('erp.management_2fa')) {
            return back()->withErrors(['code' => 'Verifikasi dua langkah wajib untuk akun manajemen.']);
        }
        if (! Hash::check($d['password'], $u->password) || ! Totp::verify((string) $u->two_factor_secret, $d['code'])) {
            return back()->withErrors(['code' => 'Password atau kode salah.']);
        }
        $u->forceFill(['two_factor_secret' => null, 'two_factor_enabled' => false])->save();

        return redirect()->route('2fa.setup')->with('status', 'Verifikasi dua langkah dimatikan.');
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
