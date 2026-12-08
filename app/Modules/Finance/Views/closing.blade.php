@extends('layouts.app')
@section('title', 'Tutup Buku')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
@php $label = ['closed' => ['Ditutup', 'badge-neutral'], 'reopened' => ['Dibuka ulang', 'badge-warning']]; @endphp
<x-page-header title="Tutup buku" subtitle="Mengunci bulan yang sudah selesai: setelah ditutup tidak ada jurnal baru bertanggal di bulan itu. Bulan hanya bisa ditutup bila semua outlet sudah sinkron setelah akhir bulan dan semua selisih rekonsiliasi diberi keterangan." />
@include('finance::_tabs')
@foreach($stale as $o)<div class="alert alert-warning mb-3 text-sm">Data {{ $o->name }} mungkin belum lengkap.</div>@endforeach
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
    <thead><tr><th>Bulan</th><th>Status</th><th>Catatan</th><th></th></tr></thead>
    <tbody>@foreach($periods as $p)@php $row = $rows[$p] ?? null; $s = $row ? $label[$row->status] : ['Terbuka', 'badge-success']; $isClosed = $row?->status === 'closed'; @endphp<tr>
        <td>{{ \App\Core\Finance\Closing::monthName($p) }}</td><td><span class="badge badge-sm {{ $s[1] }}">{{ $s[0] }}</span></td>
        <td class="text-xs text-base-content/70">{{ $row?->reopen_reason ? 'Dibuka ulang: '.$row->reopen_reason : $row?->note }}</td>
        <td>@if(! $isClosed && $isFinance && $p < now()->format('Y-m') && $blockers[$p]->isNotEmpty())
                <button class="btn btn-sm" disabled>Tutup Bulan</button><div class="text-xs text-error mt-1">Belum sinkron: {{ $blockers[$p]->pluck('name')->implode(', ') }}</div>
            @elseif(! $isClosed && $isFinance && $p < now()->format('Y-m'))
                <form method="POST" action="{{ route('finance.closing.close') }}" class="flex gap-1">@csrf<input type="hidden" name="period" value="{{ $p }}"><input name="reason" placeholder="Alasan (bila ada yang belum beres)" class="input input-bordered input-sm w-56"><button class="btn btn-sm btn-primary">Tutup Bulan</button></form>
            @elseif($isClosed && $isOwner)
                <form method="POST" action="{{ route('finance.closing.reopen') }}" class="flex gap-1">@csrf<input type="hidden" name="period" value="{{ $p }}"><input name="reason" placeholder="Alasan membuka ulang" class="input input-bordered input-sm w-56"><button class="btn btn-sm">Buka Ulang</button></form>@endif</td></tr>@endforeach</tbody>
</table></div>
@if($exceptions->isNotEmpty())<div class="alert alert-error mt-4 text-sm" data-period-exceptions><div><div class="font-semibold">Data masuk ke periode yang sudah ditutup (belum dijurnal)</div>@foreach($exceptions as $e)<div>{{ $e->message }}</div>@endforeach<div class="text-xs">Owner dapat membuka ulang bulan itu; data akan dijurnal ke tanggal aslinya.</div></div></div>@endif
@if($warnings)<div class="alert alert-warning mt-4 text-sm"><div><div class="font-semibold">Belum beres untuk bulan lalu:</div>@foreach($warnings as $w)<div>{{ $w }}</div>@endforeach<div class="text-xs">Tetap bisa ditutup dengan mengisi alasan.</div></div></div>@endif
@endsection
