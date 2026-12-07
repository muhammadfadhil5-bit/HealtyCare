@extends('layouts.app')
@section('title', 'Ubah profil pengguna')
@section('content')
<a class="link link-primary text-sm" href="{{ route('users.index') }}">← Kembali ke Pengguna</a><h1 class="mt-2 mb-4 text-2xl font-semibold">Ubah profil</h1>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('users.update', $staff) }}" class="erp-panel max-w-2xl space-y-4 p-4 md:p-6">@csrf @method('PUT')
    <label class="form-control"><span class="label-text">Nama pengguna</span><div class="erp-readonly">{{ $staff->username }}</div></label>
    <label class="form-control"><span class="label-text">Peran</span><div class="erp-readonly">{{ collect(config('rbac.outlet_staff_roles'))->mapWithKeys(fn ($r) => [$r => config("rbac.labels.$r")])->all()[$staff->role] ?? $staff->role }}</div></label>
    <label class="form-control"><span class="label-text">Nama tampilan <span class="text-error">* wajib</span></span><input name="name" value="{{ old('name', $staff->name) }}" class="input input-bordered" required maxlength="150"></label>
    <label class="form-control"><span class="label-text">Kontak</span><input name="contact" value="{{ old('contact', $staff->contact) }}" class="input input-bordered" maxlength="50"></label>
    <div class="erp-form-actions"><a href="{{ route('users.index') }}" class="btn btn-outline">Kembali</a><button class="btn btn-primary">Simpan</button></div>
</form>
@endsection
