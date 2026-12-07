<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>Verifikasi · Healthcare ERP</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="flex min-h-screen items-center justify-center bg-base-200 p-4">
<form method="POST" action="{{ route('2fa.challenge') }}" class="card w-full max-w-md border border-base-300 bg-base-100 shadow-sm"><div class="card-body gap-4">@csrf
    <h1 class="text-xl font-semibold text-base-content">Verifikasi dua langkah</h1><p class="text-base-content/75">Masukkan 6 digit dari aplikasi authenticator.</p>
    @error('code')<div class="alert alert-error" role="alert">{{ $message }}</div>@enderror
    <label class="form-control"><span class="label-text mb-1">Kode autentikasi <span class="text-error">* wajib</span></span><input name="code" inputmode="numeric" autocomplete="one-time-code" autofocus class="input input-bordered w-full tracking-widest text-center" required></label>
    <button class="btn btn-primary w-full">Verifikasi</button>
</div></form></body></html>
