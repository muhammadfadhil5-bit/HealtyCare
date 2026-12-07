@extends('layouts.app')
@section('title', 'Absensi')
@section('content')
<div class="flex items-center justify-between mb-4 max-w-xl"><h1 class="text-2xl font-semibold">Absensi</h1>@if($canRecap)<a href="{{ route('attendance.recap') }}" class="btn btn-sm">Rekap staf</a>@endif</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="bg-base-100 rounded-xl shadow p-4 max-w-md text-sm mb-6">
    <div class="mb-2">Hari ini: {{ $today ? 'masuk '.$today->check_in.($today->check_out ? ', pulang '.$today->check_out : '') : 'belum absen' }}</div>
    <form method="POST" id="att" action="{{ $today ? route('attendance.out') : route('attendance.in') }}">@csrf
        <input type="hidden" name="latitude" id="lat"><input type="hidden" name="longitude" id="lng"><input type="hidden" name="method" value="gps">
        <button type="button" onclick="go()" class="bg-primary text-base-100 rounded-lg px-4 py-2 btn" @disabled($today && $today->check_out)>{{ $today ? 'Absen pulang' : 'Absen masuk' }} (GPS)</button>
    </form>
    <p class="text-xs text-base-content/65 mt-2">Lokasi diperiksa terhadap radius area kerja outlet. Metode finger/NFC/wajah dapat ditambahkan lewat adapter.</p>
</div>
<h2 class="font-semibold mb-2">Riwayat saya</h2>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto max-w-xl"><table class="w-full text-sm table"><tr><th class="p-3">Tanggal</th><th>Masuk</th><th>Pulang</th><th>Metode</th></tr>@if($logs->isEmpty())<tr class="border-t"><td class="p-3 text-base-content/65" colspan="4">Belum ada riwayat absensi.</td></tr>@endif @foreach($logs as $l)<tr class="border-t"><td class="p-3">{{ \Illuminate\Support\Carbon::parse($l->work_date)->format('d M Y') }}</td><td>{{ $l->check_in }}</td><td>{{ $l->check_out }}</td><td>{{ $l->method }}</td></tr>@endforeach</table></div>
<script>
function go(){ if(!navigator.geolocation){alert('Perangkat tidak mendukung GPS');return;}
 navigator.geolocation.getCurrentPosition(p=>{document.getElementById('lat').value=p.coords.latitude;document.getElementById('lng').value=p.coords.longitude;document.getElementById('att').submit();},()=>alert('Izin lokasi ditolak'),{enableHighAccuracy:true,timeout:15000}); }
</script>
@endsection
