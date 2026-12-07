@extends('layouts.app')
@section('title', $patient->exists ? 'Ubah Pasien' : 'Pasien Baru')
@section('content')
<h1 class="text-2xl font-semibold mb-4">{{ $patient->exists ? 'Ubah data pasien' : 'Pasien baru' }}</h1>
@unless($patient->exists)
<form method="GET" action="{{ route('patients.create') }}" class="flex gap-2 mb-4 max-w-2xl text-sm erp-search"><label class="form-control w-full"><span class="label-text">NIK pasien untuk pencarian di semua cabang</span><input name="nik" maxlength="16" placeholder="Masukkan NIK" class="input input-bordered flex-1"></label><button class="btn btn-primary">Cari</button></form>
@if(isset($remote) && $remote)
    @if($remote['found'] ?? false)<div class="mb-4 max-w-2xl bg-info/10 border border-info/40 rounded-lg p-3 text-sm">Data induk ditemukan dan sudah diisikan. Riwayat kunjungan di cabang lain: @foreach($remote['visits'] as $v)<span class="mr-2">{{ $v['outlet'] }} ({{ $v['date'] }}, {{ $v['poli'] }})</span>@endforeach<div class="text-xs text-base-content/65 mt-1">Isi rekam medis tidak ikut terbawa.</div></div>
    @else<div class="mb-4 text-sm text-base-content/65">NIK tidak ditemukan di cabang lain.</div>@endif
@endif
@endunless
<form method="POST" action="{{ $patient->exists ? route('patients.update', $patient) : route('patients.store') }}" class="bg-base-100 rounded-xl shadow p-6 space-y-4 max-w-2xl">
    @csrf @if($patient->exists) @method('PUT') @endif
    @if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="col-span-1 md:col-span-2"><label for="pf-name" class="block text-sm mb-1">Nama lengkap</label><input id="pf-name" name="name" value="{{ old('name', $patient->name) }}" class="w-full border rounded-lg px-3 py-2" required></div>
        <div><label for="pf-nik" class="block text-sm mb-1">NIK</label><input id="pf-nik" name="nik" maxlength="16" value="{{ old('nik', $patient->nik) }}" class="w-full border rounded-lg px-3 py-2"></div>
        <div><label for="pf-phone" class="block text-sm mb-1">Telepon</label><input id="pf-phone" name="phone" value="{{ old('phone', $patient->phone) }}" class="w-full border rounded-lg px-3 py-2"></div>
        <div><label for="pf-birth_date" class="block text-sm mb-1">Tanggal lahir</label><input id="pf-birth_date" type="date" name="birth_date" value="{{ old('birth_date', $patient->birth_date?->toDateString()) }}" class="w-full border rounded-lg px-3 py-2" required></div>
        <div><label for="pf-sex" class="block text-sm mb-1">Jenis kelamin</label><select id="pf-sex" name="sex" class="w-full border rounded-lg px-3 py-2"><option value="L" @selected(old('sex', $patient->sex) === 'L')>Laki-laki</option><option value="P" @selected(old('sex', $patient->sex) === 'P')>Perempuan</option></select></div>
        <div class="col-span-1 md:col-span-2"><label for="pf-address" class="block text-sm mb-1">Alamat</label><textarea id="pf-address" name="address" rows="2" class="w-full border rounded-lg px-3 py-2">{{ old('address', $patient->address) }}</textarea></div>
        <div class="col-span-1 md:col-span-2"><label for="pf-allergies" class="block text-sm mb-1">Alergi</label><input id="pf-allergies" name="allergies" value="{{ old('allergies', $patient->allergies) }}" class="w-full border rounded-lg px-3 py-2"></div>
        @if($patient->exists)<label class="col-span-1 md:col-span-2 flex items-start gap-2 text-sm"><input type="checkbox" name="share_history" value="1" class="checkbox checkbox-sm mt-0.5" @checked(old('share_history', $patient->share_history))> Pasien setuju riwayat pemeriksaan dibagikan ke cabang lain (C38)</label>@endif
        <div class="col-span-1 md:col-span-2"><label for="pf-ihs_number" class="block text-sm mb-1">Nomor IHS SATUSEHAT (opsional)</label><input id="pf-ihs_number" name="ihs_number" value="{{ old('ihs_number', $patient->ihs_number) }}" class="w-full border rounded-lg px-3 py-2"></div>
    </div>
    <button class="bg-primary text-base-100 rounded-lg px-5 py-2 btn">Simpan</button>
</form>
@endsection
