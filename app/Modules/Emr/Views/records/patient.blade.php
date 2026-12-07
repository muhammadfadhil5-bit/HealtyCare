@extends('layouts.app')
@section('title', 'Riwayat '.$p->name)
@section('content')
<a href="{{ route('emr.records') }}" class="text-sm text-base-content/65">← Rekam Medis</a>
@include('emr::records._header')
@if(session('cross_branch'))<div class="alert alert-warning mb-4 text-sm" role="status">{{ session('cross_branch') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4 text-sm">@foreach($errors->all() as $er)<div>{{ $er }}</div>@endforeach</div>@endif
@php $sm = $summary; @endphp
<div class="grid gap-4 lg:grid-cols-3 mb-4 text-sm">
    <div class="bg-base-100 rounded-xl shadow p-4"><h2 class="font-semibold mb-1">Alergi</h2><p class="text-lg {{ $p->allergies ? 'text-error font-semibold' : '' }}">{{ $p->allergies ?: 'Tidak ada alergi tercatat' }}</p>
        <h2 class="font-semibold mt-3 mb-1">Diagnosa yang sering (12 bulan)</h2>@forelse($sm['frequent'] as $dx => $n)<div>{{ $dx }} · {{ $n }}×</div>@empty<div class="text-base-content/65">—</div>@endforelse</div>
    <div class="bg-base-100 rounded-xl shadow p-4"><h2 class="font-semibold mb-1">Kunjungan terakhir</h2>
        @if($l = $sm['last'])<div>{{ $l['date']->format('d/m/Y') }} · {{ $l['poli'] }} · {{ $l['doctor'] }}</div><div><strong>{{ $l['dx_primary'] ?? '—' }}</strong></div>
            <h2 class="font-semibold mt-3 mb-1">Obat dari kunjungan terakhir</h2>@forelse($l['drugs'] as $d)<div>{{ $d['given'] ?: $d['name'] }} · {{ $d['qty'] }} · {{ $d['instruction'] }}@if($d['given']) <span class="badge badge-sm badge-info">Diganti farmasi</span>@endif</div>@empty<div class="text-base-content/65">—</div>@endforelse
        @else<p class="text-base-content/65">Belum ada riwayat kunjungan.</p>@endif</div>
    <div class="bg-base-100 rounded-xl shadow p-4"><h2 class="font-semibold mb-1">Hasil penunjang terbaru</h2>@forelse($sm['results'] as $r)<div>{{ $r['kind'] }} {{ $r['name'] }}: {{ $r['text'] }}@if($r['flag'] === 'kritis') <span class="badge badge-sm badge-error">Kritis</span>@endif @if($r['corrected']) <span class="badge badge-sm badge-info">Dikoreksi</span>@endif</div>@empty<div class="text-base-content/65">—</div>@endforelse</div>
</div>
<div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Kunjungan</h2>
    @if($p->share_history)<form method="POST" action="{{ route('emr.records.cross-branch', $p) }}">@csrf<button class="btn btn-sm btn-outline">Tampilkan riwayat cabang lain</button></form>@endif</div>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto mb-4"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Tanggal</th><th>Poli</th><th>Dokter</th><th>Keluhan</th><th>Diagnosa utama</th><th>Penanda</th><th></th></tr></thead>
    <tbody>@forelse($entries as $e)
        <tr><td class="whitespace-nowrap">{{ $e['date']->format('d/m/Y') }} {{ $e['time'] }}</td><td>{{ $e['poli'] }}</td><td>{{ $e['doctor'] }}</td>
            @if($e['locked'])
                <td>{{ \Illuminate\Support\Str::limit($e['complaint'], 60) }}</td><td>{{ $e['dx_primary'] ?? '—' }}</td>
                <td>@foreach($e['flags'] as $f)<span class="badge badge-sm badge-ghost mr-1 whitespace-nowrap">{{ $f }}</span>@endforeach</td>
                <td class="text-right"><a class="btn btn-sm btn-ghost btn-square" href="{{ route('emr.records.visit', $e['visit']) }}" title="Lihat kunjungan" aria-label="Lihat kunjungan"><x-menu-icon name="eye" /><span class="sr-only">Lihat kunjungan</span></a></td>
            @else
                <td colspan="4" class="text-base-content/65">Sedang diperiksa oleh {{ $e['doctor'] }}</td>
            @endif</tr>
    @empty<tr><td colspan="7" class="text-base-content/65">Belum ada riwayat kunjungan.</td></tr>@endforelse</tbody>
</table></div>
<x-pagination :items="$visits" label="kunjungan" />
<div class="bg-base-100 rounded-xl shadow p-4 mt-4 text-sm">
    <h2 class="font-semibold mb-2">Dokumen</h2>
    @forelse($documents as $doc)<div class="border-t py-1.5"><a class="link" target="_blank" href="{{ route('emr.records.document', $doc) }}">{{ $doc->name }}</a> · {{ \App\Models\PatientDocument::CATEGORIES[$doc->category] ?? $doc->category }} · {{ $doc->created_at->format('d/m/Y') }} · {{ $doc->uploaded_by_name }}</div>
    @empty<p class="text-base-content/65">Belum ada dokumen.</p>@endforelse
    <form method="POST" action="{{ route('emr.records.upload', $p) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap gap-2">@csrf
        <select name="category" class="select select-bordered select-sm">@foreach(\App\Models\PatientDocument::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        <input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="file-input file-input-bordered file-input-sm"><button class="btn btn-sm btn-outline">Unggah Dokumen</button>
    </form>
</div>
@endsection
