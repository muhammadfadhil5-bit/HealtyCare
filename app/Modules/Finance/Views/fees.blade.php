@extends('layouts.app')
@section('title', 'Rekap Fee Nakes')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); @endphp
<x-page-header title="Rekap fee nakes" subtitle="Fee nakes dibayarkan melalui slip gaji. Finance memeriksa dan mengesahkan rekap periode sebelum payroll; hanya fee yang disahkan yang masuk slip." />
@include('finance::_tabs')
@if(session('status'))<div class="alert alert-success mb-4 text-sm">{{ session('status') }}</div>@endif
@can('fees.verify')
<form method="POST" action="{{ route('finance.fees.verify') }}" class="card bg-base-100 shadow-sm mb-4"><div class="card-body flex-row flex-wrap items-center gap-2 p-4 text-sm">@csrf
    <span class="font-semibold">Sahkan rekap fee s.d. periode</span><input name="period" value="{{ now()->format('Y-m') }}" class="input input-bordered input-sm w-28" aria-label="Periode"><button class="btn btn-sm btn-primary">Sahkan</button></div></form>
@endcan
<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4 text-sm"><div class="font-semibold">Belum masuk slip</div>
    @forelse($rows as $r)<div class="flex items-center gap-3 border-t border-base-200 py-2"><span class="flex-1">{{ $r->doctor_name }} · {{ $r->n }} item</span><b>{{ $rp($r->total) }}</b></div>
    @empty<div class="text-base-content/60">Tidak ada.</div>@endforelse
    @if($verified)<div class="text-xs text-base-content/60 mt-2">Pengesahan terakhir: {{ $verified->period }} · {{ $verified->count }} tindakan · {{ $rp($verified->total) }}</div>@endif</div></div>
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4 text-sm"><div class="font-semibold">Terakhir dibayar (lewat slip)</div>@forelse($paid as $p)<div class="flex justify-between border-t border-base-200 py-1.5"><span>{{ $p->doctor_name }} · {{ $p->item_description }}</span><span>{{ $rp($p->amount) }}</span></div>@empty<div class="text-base-content/60">Belum ada.</div>@endforelse</div></div>
</div>
@endsection
