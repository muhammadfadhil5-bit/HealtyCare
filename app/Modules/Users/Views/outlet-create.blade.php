@extends('layouts.app')
@section('title', 'Akun baru')
@section('content')
<a class="link link-primary text-sm" href="{{ route('users.index') }}">← Kembali ke Pengguna</a>
<h1 class="mt-2 mb-4 text-2xl font-semibold">Akun baru</h1>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('users.store') }}" class="erp-panel max-w-3xl space-y-4 p-4 md:p-6" data-account-form>@csrf
    <h2 class="erp-section-title">Data akun</h2>
    <div class="alert alert-info"><span>Password sementara dibuat otomatis dan ditampilkan sekali setelah akun disimpan. Staf wajib menggantinya saat login pertama.</span></div>
    <div class="form-sections">
        <label class="form-control"><span class="label-text">Nama lengkap <span class="text-error">* wajib</span></span><input name="name" value="{{ old('name') }}" class="input input-bordered w-full" required maxlength="150"></label>
        <label class="form-control"><span class="label-text">Nama pengguna <span class="text-error">* wajib</span></span><input name="username" value="{{ old('username') }}" class="input input-bordered w-full @error('username') input-error @enderror" required maxlength="80" autocomplete="username">@error('username')<span class="label-text-alt text-error">{{ $message }}</span>@enderror</label>
        <label class="form-control"><span class="label-text">Peran <span class="text-error">* wajib</span></span><select name="role" class="select select-bordered w-full" required><option value="">Pilih peran</option>@foreach(collect(config('rbac.outlet_staff_roles'))->mapWithKeys(fn ($r) => [$r => config("rbac.labels.$r")])->all() as $role => $label)<option value="{{ $role }}" @selected(old('role') === $role)>{{ $label }}</option>@endforeach</select></label>
        <label class="form-control"><span class="label-text">Kontak</span><input name="contact" value="{{ old('contact') }}" class="input input-bordered w-full" maxlength="50"></label>
    </div>
    <div class="erp-form-actions"><a href="{{ route('users.index') }}" class="btn btn-outline">Kembali</a><button class="btn btn-primary" data-save-button>Simpan</button></div>
</form>
<script>document.querySelector('[data-account-form]')?.addEventListener('submit',function(){const button=this.querySelector('[data-save-button]');button.disabled=true;button.innerHTML='<span class="loading loading-spinner loading-sm"></span> Menyimpan';});</script>
@endsection
