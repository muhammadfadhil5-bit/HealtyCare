@extends('layouts.app')
@section('title', 'Absensi')
@section('content')
<x-page-header title="Absensi" subtitle="Rekap kehadiran per periode, pegawai yang belum absen hari ini, dan titik GPS tiap outlet." />
@include('hrpayroll::_tabs')
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="GET" class="mb-3 flex items-end gap-2 text-sm"><input name="periode" value="{{ $period }}" class="input input-bordered input-sm w-32"><button class="btn btn-sm">Tampilkan</button></form>
<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>Pegawai</th><th class="text-right">Hari hadir {{ $period }}</th></tr></thead>
@forelse($recap as $r)<tr><td>{{ $r->name }}</td><td class="text-right">{{ $r->days }}</td></tr>@empty<tr><td colspan="2" class="text-base-content/65">Belum ada absensi.</td></tr>@endforelse</table></div>
<div class="rounded-xl bg-base-100 p-4 shadow"><h2 class="mb-2 font-semibold">Belum absen hari ini ({{ $absentToday->count() }})</h2>
@foreach($absentToday as $e)<div class="text-sm">{{ $e->name }}</div>@endforeach</div>
</div>
<h2 class="mb-2 mt-6 font-semibold">Titik dan radius absen per outlet</h2>
@foreach($outlets as $o)
<form method="POST" action="{{ route('payroll.geofence', $o) }}" class="mb-2 flex flex-wrap items-center gap-2 rounded-xl bg-base-100 p-3 text-sm shadow">@csrf
    <div class="w-48 font-medium">{{ $o->name }}</div>
    <input name="latitude" value="{{ $o->latitude }}" placeholder="Latitude" class="input input-bordered input-sm w-32"><input name="longitude" value="{{ $o->longitude }}" placeholder="Longitude" class="input input-bordered input-sm w-32">
    <input name="geofence_m" type="number" value="{{ $o->geofence_m ?: 100 }}" class="input input-bordered input-sm w-24"> m
    @can('hr.employees.manage')<button class="btn btn-outline btn-sm">Simpan</button>@endcan</form>
@endforeach
@endsection
