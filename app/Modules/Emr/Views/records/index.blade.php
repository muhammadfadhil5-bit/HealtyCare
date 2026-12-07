@extends('layouts.app')
@section('title', 'Rekam Medis')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Rekam Medis</h1>
<div class="bg-base-100 rounded-xl shadow p-4 mb-4 text-sm">
    <h2 class="font-semibold mb-2">Menunggu dibaca</h2>
    @forelse($readings as $r)
        <div class="flex items-center justify-between gap-2 border-t py-1.5"><span>{{ $r->ready_at?->format('d/m/Y') ?? $r->ordered_at }} · {{ $r->visit->patient->name }} · {{ $r->visit->patient->birth_date?->format('d/m/Y') }} · {{ $r->visit->patient->mrn }} · {{ $r->exam_name }}</span><a class="btn btn-sm btn-primary" href="{{ route('emr.readings.show', $r) }}">Baca</a></div>
    @empty<p class="text-base-content/65">Tidak ada gambar yang menunggu dibaca.</p>@endforelse
</div>
<form method="GET" action="{{ route('emr.records') }}" class="bg-base-100 rounded-xl shadow p-4 mb-4 grid gap-2 text-sm sm:grid-cols-3 lg:grid-cols-6 items-end">
    <label><span class="text-base-content/65">No. RM</span><input name="mrn" value="{{ $s['mrn'] ?? '' }}" class="input input-bordered input-sm min-h-11 w-full"></label>
    <label><span class="text-base-content/65">NIK</span><input name="nik" value="{{ $s['nik'] ?? '' }}" inputmode="numeric" class="input input-bordered input-sm min-h-11 w-full"></label>
    <label><span class="text-base-content/65">No. BPJS</span><input name="bpjs" value="{{ $s['bpjs'] ?? '' }}" class="input input-bordered input-sm min-h-11 w-full"></label>
    <label><span class="text-base-content/65">Nama</span><input name="name" value="{{ $s['name'] ?? '' }}" class="input input-bordered input-sm min-h-11 w-full"></label>
    <label><span class="text-base-content/65">Tanggal lahir</span><input type="date" name="dob" value="{{ $s['dob'] ?? '' }}" class="input input-bordered input-sm min-h-11 w-full"></label>
    <button class="btn btn-primary btn-sm min-h-11">Cari</button>
</form>
@if($message)<div class="alert {{ $patients->isEmpty() ? 'alert-warning' : 'alert-info' }} mb-4 text-sm" role="status">{{ $message }}</div>@endif
@if($patients->isNotEmpty())
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Nama</th><th>JK</th><th>Tanggal lahir</th><th>Umur</th><th>No. RM</th><th>NIK</th><th>Kunjungan terakhir</th></tr></thead>
    <tbody>@foreach($patients as $pt)
        <tr class="hover cursor-pointer" onclick="location.href='{{ route('emr.records.patient', $pt) }}'"><td><a class="link" href="{{ route('emr.records.patient', $pt) }}">{{ $pt->name }}</a></td><td>{{ $pt->sex }}</td><td>{{ $pt->birth_date?->format('d/m/Y') }}</td><td>{{ $pt->age }} th</td><td class="font-mono">{{ $pt->mrn }}</td>
            <td class="font-mono">{{ $pt->nik ? substr($pt->nik, 0, 5).'******'.substr($pt->nik, -5) : '—' }}</td>
            <td>{{ optional(\App\Models\Visit::where('patient_id', $pt->id)->max('visit_date'), fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y')) ?? '—' }}</td></tr>
    @endforeach</tbody>
</table></div>
@endif
@endsection
