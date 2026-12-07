@extends('layouts.app')
@section('title', 'Pemeriksaan')
@section('content')
<h1 class="text-2xl font-semibold mb-4">Pemeriksaan</h1>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Tiket</th><th>Pasien</th><th>Umur</th><th>Poli</th><th>Keluhan</th><th>Status</th><th></th></tr></thead>
    @forelse($visits as $v)
        <tr class="border-t"><td class="p-3 font-mono">{{ $v->queue_code }}</td>
            <td>{{ $v->patient->name }}@if($v->patient->allergies) <span class="badge badge-error badge-xs">Alergi</span>@endif<div class="text-xs text-base-content/65">{{ $v->patient->mrn }}</div></td>
            <td>{{ $v->patient->age }} th</td><td>{{ $polis[$v->poli] ?? $v->poli }}</td><td>{{ $v->complaint }}</td><td><span class="badge badge-info">RME Draf</span></td>
            <td class="text-right"><a class="btn btn-sm btn-primary" href="{{ route('emr.show', $v) }}">Lanjutkan</a></td></tr>
    @empty
        <tr><td class="p-4 text-base-content/65" colspan="7">Tidak ada pemeriksaan yang masih Draf.</td></tr>
    @endforelse
</table></div>
@endsection
