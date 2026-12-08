@extends('layouts.app')
@section('title', 'Calon Pasien Ganda')
@section('content')
<x-page-header title="Calon pasien ganda" subtitle="Pasien dengan nama, tanggal lahir, dan jenis kelamin sama tanpa NIK. Pasien dengan NIK sama digabung otomatis; penggabungan bisa dibatalkan di sini." />
<a href="{{ route('patients.index') }}" class="btn btn-sm mb-3">← Kembali ke Pasien</a>
@if($error)<div class="alert alert-warning mb-3 text-sm">{{ $error }}</div>@endif
@error('dup')<div class="alert alert-error mb-3 text-sm">{{ $message }}</div>@enderror
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm" data-duplicates>
    <thead><tr><th>Pasien baru</th><th>Data yang sudah ada</th><th>Tgl lahir · L/P</th><th>Alasan</th><th></th></tr></thead>
    <tbody>@forelse($rows as $r)<tr>
        <td>{{ $r->new_name }}<div class="text-xs text-base-content/60">{{ $r->new_mrn }}</div></td>
        <td>{{ $r->main_name }}<div class="text-xs text-base-content/60">{{ $r->main_mrn }}</div></td>
        <td>{{ $r->birth_date }} · {{ $r->sex }}</td>
        <td>{{ $r->reason === 'nik' ? 'NIK sama (otomatis)' : 'Identitas sama' }}</td>
        <td class="flex gap-1">@if($r->status === 'pending')
            <form method="POST" action="{{ route('patients.duplicates.decide', $r->id) }}">@csrf<input type="hidden" name="action" value="merge"><button class="btn btn-xs btn-primary">Gabung</button></form>
            <form method="POST" action="{{ route('patients.duplicates.decide', $r->id) }}">@csrf<input type="hidden" name="action" value="reject"><button class="btn btn-xs">Bukan orang yang sama</button></form>
        @else<span class="badge badge-sm">Digabung</span>
            <form method="POST" action="{{ route('patients.duplicates.decide', $r->id) }}">@csrf<input type="hidden" name="action" value="undo"><button class="btn btn-xs">Batal gabung</button></form>@endif</td>
    </tr>@empty<tr><td colspan="5" class="text-center text-base-content/60 p-4">Tidak ada calon pasien ganda.</td></tr>@endforelse</tbody>
</table></div>
@endsection
