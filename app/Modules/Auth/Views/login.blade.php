<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Masuk · HealtyCare</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .login-bg{background:radial-gradient(circle at 92% 8%,#ffffffcc 0 12rem,transparent 12.1rem),radial-gradient(circle at 4% 96%,#ffffff99 0 9rem,transparent 9.1rem),linear-gradient(135deg,#f1f5f4 0%,#e6eeec 45%,#9fbcb7 100%)}
        .login-input{display:flex;align-items:center;gap:.6rem;height:3rem;border:1px solid #d4dedc;border-radius:.85rem;background:#fff;padding:0 .9rem;transition:border-color .15s,box-shadow .15s}
        .login-input:focus-within{border-color:#0b5f56;box-shadow:0 0 0 3px #0b5f5620}
        .login-input.is-error{border-color:#dc2626}
        .login-input input,.login-input select{flex:1;min-width:0;height:100%;border:0;outline:0;background:transparent;font-size:.95rem;color:#0f2a27}
        .login-input select{appearance:none;cursor:pointer}
        .login-icon{width:1.1rem;height:1.1rem;color:#7c8f8c;flex-shrink:0}
    </style>
</head>
<body class="login-bg flex min-h-screen items-center justify-center p-4">
<main class="w-full max-w-[28rem] rounded-3xl bg-white px-8 py-9 shadow-[0_20px_60px_-25px_rgba(4,51,46,.35)]">
    <div class="flex flex-col items-center text-center">
        <x-brand-logo size="size-[4.75rem]" />
        <h1 class="mt-5 text-[1.6rem] font-bold leading-tight text-[#0b5f56]">HealtyCare</h1>
        <p class="mt-1 text-sm text-[#5d6f6c]">Sistem ERP Klinik · Masuk ke cabang Anda</p>
        @if(app()->environment('local'))
            <form method="POST" action="{{ route('dev.mode') }}" class="mt-2 inline-flex rounded-full bg-[#0b5f56]/8 p-0.5 text-[11px] font-medium" data-mode-switch>@csrf
                <span class="sr-only">Mode server (pengembangan)</span>
                @foreach(['local' => 'Lokal', 'cloud' => 'Cloud'] as $m => $label)
                    <button name="mode" value="{{ $m }}" @if(config('erp.mode') === $m) disabled aria-pressed="true" @else aria-pressed="false" @endif
                        class="rounded-full px-2.5 py-0.5 {{ config('erp.mode') === $m ? 'bg-[#0b5f56] text-white' : 'text-[#0b5f56] hover:bg-[#0b5f56]/10' }}" title="{{ config('erp.mode') === $m ? 'Mode aktif' : "Ganti ke mode $label (mengubah ERP_MODE di .env)" }}">Server {{ $label }}</button>
                @endforeach
            </form>
        @else
            <span class="mt-2 rounded-full bg-[#0b5f56]/8 px-2.5 py-0.5 text-[11px] font-medium text-[#0b5f56]">Server {{ config('erp.mode') === 'cloud' ? 'Cloud' : 'Lokal' }}</span>
        @endif
    </div>

    <form method="POST" action="{{ url('/login') }}" class="mt-7 space-y-5" id="login-form">@csrf
        @if(session('status'))<div class="rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())
            <div class="rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        @endif

        <div>
            <label for="login-email" class="mb-1.5 block text-sm font-semibold text-[#0f2a27]">Email atau Username</label>
            <div class="login-input @error('email') is-error @enderror">
                <svg class="login-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M4.8 20c1.2-3.6 4-5.4 7.2-5.4s6 1.8 7.2 5.4"/></svg>
                <input id="login-email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username">
                @if($demoAccounts->isNotEmpty())
                    <label for="demo-account" class="sr-only">Pilih akun demo</label>
                    <select id="demo-account" class="!flex-none w-6" title="Pilih akun testing" aria-label="Pilih akun testing">
                        <option value=""></option>
                        @foreach($demoAccounts as $a)<option value="{{ $a['login'] }}">{{ $a['role'] }} · {{ $a['login'] }}</option>@endforeach
                    </select>
                    <svg class="login-icon pointer-events-none -ml-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                @endif
            </div>
            @if($demoAccounts->isNotEmpty())<p class="mt-1.5 text-xs text-[#7c8f8c]">Pilih akun untuk mengisi username dan kata sandi testing otomatis.</p>@endif
        </div>

        <div>
            <label for="login-password" class="mb-1.5 block text-sm font-semibold text-[#0f2a27]">Kata Sandi</label>
            <div class="login-input">
                <svg class="login-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg>
                <input id="login-password" name="password" type="password" required autocomplete="current-password">
                <button type="button" id="toggle-password" class="text-[#33433f] hover:text-[#0b5f56]" aria-label="Tampilkan kata sandi" aria-pressed="false">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12s3.3-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.3 6.5-9.5 6.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.6"/></svg>
                </button>
            </div>
        </div>

        <label class="flex cursor-pointer items-center gap-2.5 text-sm text-[#5d6f6c]">
            <input type="checkbox" name="remember" value="1" class="checkbox checkbox-sm rounded-full border-[#c7d3d1] [--chkbg:#0b5f56] [--chkfg:white]">
            Ingat saya di perangkat ini
        </label>

        <button class="h-12 w-full rounded-xl bg-[#0b5f56] text-base font-semibold text-white transition hover:bg-[#094d46] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0b5f56]">Masuk</button>
        <div class="text-center"><button type="button" class="text-sm font-semibold text-[#0b5f56] hover:underline" onclick="document.getElementById('login-help').showModal()">Lupa sandi?</button></div>
    </form>

    <div class="mt-7 border-t border-[#e3eae8] pt-5 text-center text-sm text-[#7c8f8c]">
        Butuh bantuan login? <button type="button" class="font-semibold text-[#0b5f56] hover:underline" onclick="document.getElementById('login-help').showModal()">Hubungi admin klinik</button>
    </div>
</main>

<dialog id="login-help" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box">
        <h2 class="text-lg font-semibold">Lupa kata sandi?</h2>
        <p class="mt-2 text-sm text-base-content/75">Minta admin outlet atau SDM mereset kata sandi Anda dari menu <strong>Pengguna</strong>. Anda akan menerima kata sandi sementara dan wajib menggantinya saat masuk.</p>
        <div class="modal-action"><form method="dialog"><button class="btn">Mengerti</button></form></div>
    </div>
    <form method="dialog" class="modal-backdrop"><button aria-label="Tutup">Tutup</button></form>
</dialog>

<script>
    const pwd = document.getElementById('login-password');
    document.getElementById('toggle-password').addEventListener('click', (e) => {
        const show = pwd.type === 'password';
        pwd.type = show ? 'text' : 'password';
        e.currentTarget.setAttribute('aria-pressed', String(show));
        e.currentTarget.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
    @if($demoAccounts->isNotEmpty())
    // Akun demo (lingkungan lokal saja): isi username dan kata sandi testing dari seeder.
    document.getElementById('demo-account').addEventListener('change', (e) => {
        if (!e.target.value) return;
        document.getElementById('login-email').value = e.target.value;
        pwd.value = 'password';
        e.target.value = '';
        pwd.focus();
    });
    @endif
</script>
</body>
</html>
