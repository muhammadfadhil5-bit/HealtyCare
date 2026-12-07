@extends('layouts.app')
@section('title', 'Verifikasi Dua Langkah')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Verifikasi dua langkah (TOTP)</h1>
@error('code')<div class="mb-3 text-sm text-error">{{ $message }}</div>@enderror
@if($enabled)
<form method="POST" action="{{ route('2fa.disable') }}" class="bg-base-100 rounded-xl shadow p-4 max-w-md text-sm space-y-2">@csrf<div>Status: <b class="text-success">aktif</b></div>
    <input name="password" type="password" placeholder="Password" class="w-full border rounded-lg px-3 py-2" required><input name="code" placeholder="Kode 6 digit" class="w-full border rounded-lg px-3 py-2" required><button class="border rounded-lg px-4 py-2 btn">Matikan</button></form>
@else
<form method="POST" action="{{ route('2fa.enable') }}" class="bg-base-100 rounded-xl shadow p-4 max-w-md text-sm space-y-2">@csrf
    <p>Tambahkan akun ke aplikasi authenticator dengan kunci berikut (atau tempel URI di aplikasi yang mendukungnya):</p>
    <div class="font-mono bg-base-200 rounded p-2 break-all">{{ $secret }}</div><div class="text-xs text-base-content/65 break-all">{{ $uri }}</div>
    <input name="code" placeholder="Kode 6 digit untuk konfirmasi" class="w-full border rounded-lg px-3 py-2" required><button class="bg-primary text-base-100 rounded-lg px-4 py-2 btn">Aktifkan</button></form>
@endif
@endsection
