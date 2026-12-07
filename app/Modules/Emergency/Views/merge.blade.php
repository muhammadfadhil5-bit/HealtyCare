@extends('layouts.app')
@section('title', 'Gabungkan Pasien')
@section('content')
@include('emergency::_nav', ['title' => 'Gabungkan Pasien Sementara'])
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="mb-4 rounded-xl bg-base-100 p-4 shadow text-sm">Pasien sementara: <strong>{{ $temp->name }}</strong> · No. RM {{ $temp->mrn }} · {{ $temp->sex }} · perkiraan {{ $temp->age }} th</div>
<div class="grid gap-4 lg:grid-cols-2">
    <section class="rounded-xl bg-base-100 p-4 shadow">
        <h2 class="mb-2 font-semibold">Pasien lama: gabungkan ke data asli</h2>
        <form method="GET" class="flex gap-2"><input name="q" value="{{ $q }}" placeholder="No. RM / NIK / nama" aria-label="Cari pasien asli" class="input input-bordered input-sm w-full grow"><button class="btn btn-sm btn-outline">Cari</button></form>
        <ul class="mt-3 space-y-2 text-sm">@foreach($found as $p)
            <li class="flex items-center justify-between gap-2"><span>{{ $p->name }} · {{ $p->mrn }} · {{ $p->birth_date->format('d/m/Y') }}</span>
                <form method="POST" action="{{ route('igd.merge', $temp) }}" onsubmit="return confirm('Gabungkan {{ $temp->mrn }} ke {{ $p->name }}? Kunjungan, RME, dan tagihan pindah ke pasien asli.')">@csrf<input type="hidden" name="target_id" value="{{ $p->id }}"><button class="btn btn-xs btn-primary">Gabungkan</button></form></li>
        @endforeach @if($q && $found->isEmpty())<li class="text-base-content/65">Tidak ditemukan.</li>@endif</ul>
    </section>
    <section class="rounded-xl bg-base-100 p-4 shadow">
        <h2 class="mb-2 font-semibold">Pasien baru: lengkapi data</h2>
        <form method="POST" action="{{ route('igd.complete', $temp) }}" class="space-y-2">@csrf
            <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Nama</span><input name="name" value="{{ old('name') }}" class="input input-bordered input-sm w-full"></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Tanggal lahir</span><input type="date" name="birth_date" value="{{ old('birth_date') }}" class="input input-bordered input-sm w-full"></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Jenis kelamin</span><select name="sex" class="select select-bordered select-sm w-full"><option value="L" @selected(old('sex', $temp->sex) === 'L')>Laki-laki</option><option value="P" @selected(old('sex', $temp->sex) === 'P')>Perempuan</option></select></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">NIK (opsional)</span><input name="nik" value="{{ old('nik') }}" class="input input-bordered input-sm w-full"></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Nomor HP (opsional)</span><input name="phone" value="{{ old('phone') }}" class="input input-bordered input-sm w-full"></label>
            <button class="btn btn-sm btn-primary">Jadikan Pasien Tetap</button>
        </form>
    </section>
</div>
@endsection
