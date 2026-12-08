@extends('layouts.app')
@section('title', 'Rekonsiliasi')
@section('content')
<x-page-header title="Rekonsiliasi antar departemen" subtitle="Angka yang harus cocok antar modul. Selisih perlu keterangan sebelum tutup buku." />
@include('finance::_tabs')
@if(session('status'))<div class="alert alert-success mb-4 text-sm">{{ session('status') }}</div>@endif
<form class="mb-4 flex gap-2 text-sm"><input name="period" value="{{ $period }}" class="input input-bordered input-sm w-28" aria-label="Periode"><button class="btn btn-sm">Tampilkan</button></form>
@if($unexplained)<div class="alert alert-warning mb-4 text-sm">Masih ada {{ $unexplained }} selisih rekonsiliasi tanpa keterangan.</div>@endif
@if($exceptions->isNotEmpty())<div class="alert alert-error mb-4 text-sm"><div>@foreach($exceptions as $e)<div>{{ $e->message }}</div>@endforeach</div></div>@endif
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
<thead><tr><th>Kode</th><th>Pemeriksaan</th><th class="text-right">Angka A</th><th class="text-right">Angka B</th><th class="text-right">Selisih</th><th>Keterangan</th></tr></thead>
<tbody>@forelse($rows as $r)<tr class="{{ (float) $r->diff != 0 && ! $r->report_only && ! $r->note ? 'text-error' : '' }}">
<td>{{ $r->code }}</td><td>{{ \App\Core\Integration\IntegrationService::RECON[$r->code] ?? '' }}<div class="text-xs text-base-content/60">{{ $r->label }}</div></td>
<td class="text-right tabular-nums">{{ number_format((float) $r->a, 0, ',', '.') }}</td><td class="text-right tabular-nums">{{ number_format((float) $r->b, 0, ',', '.') }}</td>
<td class="text-right tabular-nums font-semibold">{{ number_format((float) $r->diff, 0, ',', '.') }}</td>
<td>@if($r->report_only)<span class="text-xs text-base-content/60">Dilaporkan saja</span>@elseif((float) $r->diff == 0)<span class="badge badge-success badge-sm">Cocok</span>@elseif($r->note){{ $r->note }}@else<form method="POST" action="{{ route('finance.reconcile.note', $r->id) }}" class="flex gap-1">@csrf<input name="note" required placeholder="Keterangan selisih" class="input input-bordered input-xs"><button class="btn btn-xs">Simpan</button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="text-base-content/60">Belum ada data periode ini.</td></tr>@endforelse</tbody></table></div>
@endsection
