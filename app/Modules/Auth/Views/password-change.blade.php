@extends('layouts.app')
@section('title', 'Ganti password')
@section('content')
<h1 class="text-2xl font-semibold">Ganti password</h1><p class="mt-2 mb-4">Password sementara harus diganti sebelum Anda menggunakan aplikasi.</p>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('account.password.update') }}" class="erp-panel max-w-xl space-y-4 p-4 md:p-6">@csrf @method('PUT')
    <label class="form-control"><span class="label-text">Password baru</span><input type="password" name="password" class="input input-bordered" minlength="12" autocomplete="new-password" required></label>
    <label class="form-control"><span class="label-text">Ulangi password baru</span><input type="password" name="password_confirmation" class="input input-bordered" minlength="12" autocomplete="new-password" required></label>
    <button class="btn btn-primary w-full sm:w-auto">Simpan password</button>
</form>
@endsection
