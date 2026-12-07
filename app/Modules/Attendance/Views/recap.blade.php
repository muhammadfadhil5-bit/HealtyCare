@extends('layouts.app')
@section('title', 'Rekap Absensi')
@section('content')
<div class="flex items-center justify-between mb-4"><h1 class="text-2xl font-semibold">Rekap Absensi</h1><a href="{{ route('attendance.index') }}" class="btn btn-sm">Absensi saya</a></div>
<form method="GET" class="flex flex-wrap items-end gap-3 mb-4 text-sm">
    <label class="form-control flex flex-col gap-1"><span>Dari</span><input type="date" name="from" value="{{ $from }}" class="input input-bordered input-sm"></label>
    <label class="form-control flex flex-col gap-1"><span>Sampai</span><input type="date" name="to" value="{{ $to }}" class="input input-bordered input-sm"></label>
    <button class="btn btn-sm btn-primary">Tampilkan</button>
</form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto mb-6 max-w-xl"><table class="w-full text-sm table">
    <tr><th class="p-3">Staf</th><th>Hari hadir</th><th>Belum absen pulang</th></tr>
    @forelse($summary as $s)<tr class="border-t"><td class="p-3">{{ $s['name'] }}</td><td>{{ $s['days'] }}</td><td>{{ $s['open'] }}</td></tr>
    @empty<tr class="border-t"><td class="p-3 text-base-content/65" colspan="3">Tidak ada absensi pada periode ini.</td></tr>@endforelse
</table></div>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table">
    <tr><th class="p-3">Tanggal</th><th>Staf</th><th>Masuk</th><th>Pulang</th><th>Metode</th></tr>
    @foreach($logs as $l)<tr class="border-t"><td class="p-3">{{ \Illuminate\Support\Carbon::parse($l->work_date)->format('d M Y') }}</td><td>{{ $l->user_name }}</td><td>{{ $l->check_in }}</td><td>{{ $l->check_out }}</td><td>{{ $l->method }}</td></tr>@endforeach
</table></div>
@endsection
