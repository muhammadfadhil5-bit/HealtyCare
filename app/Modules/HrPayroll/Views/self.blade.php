@extends('layouts.app')
@section('title', 'Data Saya')
@section('content')
@php $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'); $st = ['diajukan' => 'Menunggu atasan', 'menunggu_hr' => 'Menunggu SDM', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak']; @endphp
<x-page-header title="Data Saya" subtitle="Jadwal, absensi, cuti, dan slip gaji Anda." />
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if(! $emp)<div class="alert alert-warning mb-4">Akun Anda belum terhubung ke data pegawai. Hubungi SDM.</div>@endif

<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
    <div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Jadwal shift saya</h2>
        <div class="text-sm">Shift tetap: {{ $shift ? $shift->name.' ('.$shift->start_time.'–'.$shift->end_time.')' : '-' }}</div>
        @foreach($schedule as $s)<div class="text-sm">{{ $s->date }} · {{ $s->shift }}</div>@endforeach</div>

    <div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Sisa cuti {{ $year }}</h2>
        <div class="text-3xl font-semibold">{{ max(0, $quota - $used) }} <span class="text-base font-normal text-base-content/65">dari {{ $quota }} hari</span></div></div>

    <div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Ajukan cuti, sakit, atau izin</h2>
        @if($emp)
        <form method="POST" action="{{ route('self.leave') }}" enctype="multipart/form-data" class="grid grid-cols-2 gap-2 text-sm">@csrf
            <select name="type" class="select select-bordered select-sm col-span-2"><option value="cuti">Cuti</option><option value="sakit">Sakit</option><option value="izin">Izin</option></select>
            <input type="date" name="start_date" required class="input input-bordered input-sm"><input type="date" name="end_date" required class="input input-bordered input-sm">
            <input name="notes" placeholder="Alasan" class="input input-bordered input-sm col-span-2">
            <label class="col-span-2 text-xs">Lampiran (surat sakit) <input type="file" name="attachment" class="file-input file-input-bordered file-input-sm w-full"></label>
            <button class="btn btn-primary btn-sm col-span-2">Kirim ke atasan</button></form>
        @endif
        @foreach($leaves as $l)<div class="mt-2 text-sm">{{ $l->type }} · {{ $l->start_date }} s/d {{ $l->end_date }} · <span class="badge badge-sm">{{ $st[$l->status] ?? $l->status }}</span></div>@endforeach</div>

    <div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Slip gaji saya</h2>
        @forelse($slips as $s)<div class="flex justify-between text-sm"><span>{{ $s->period }} · {{ $s->status === 'dibayar' ? 'Dibayar' : 'Disetujui' }}</span><span>{{ $rp($s->net) }} <a class="link link-primary ml-2" href="{{ route('self.slip', $s->id) }}">Lihat</a></span></div>
        @empty<div class="text-sm text-base-content/65">Belum ada slip.</div>@endforelse</div>

    <div class="rounded-xl bg-base-100 p-4 shadow lg:col-span-2"><h2 class="mb-2 font-semibold">Absensi saya bulan ini</h2>
        <table class="table table-sm"><thead><tr><th>Tanggal</th><th>Masuk</th><th>Pulang</th></tr></thead>
        @forelse($attendance as $a)<tr><td>{{ $a->work_date }}</td><td>{{ $a->check_in }}</td><td>{{ $a->check_out }}</td></tr>@empty<tr><td colspan="3" class="text-base-content/65">Belum ada absensi.</td></tr>@endforelse</table></div>
</div>
@endsection
