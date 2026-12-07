@extends('layouts.app')
@section('title', 'Pembayaran Fee Dokter')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
<x-page-header title="Fee dokter" subtitle="Fee yang naik dari outlet. Bayar dicatat sebagai Beban Fee Dokter; di atas {{ $rp(config('erp.finance.fee_limit')) }} perlu persetujuan Owner." />
@include('finance::_tabs')
<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4 text-sm"><div class="font-semibold">Belum dibayar</div>
    @forelse($rows as $r)<form method="POST" action="{{ route('finance.fees.pay') }}" class="flex items-center gap-3 border-t border-base-200 py-2">@csrf<input type="hidden" name="doctor_id" value="{{ $r->doctor_id }}"><span class="flex-1">{{ $r->doctor_name }} · {{ $r->n }} item</span><b>{{ $rp($r->total) }}</b>
        @if(isset($pending[$r->doctor_id]))<span class="badge badge-info badge-sm">Menunggu persetujuan</span>@elseif($isFinance)<button class="btn btn-sm">Bayar</button>@endif</form>
    @empty<div class="text-base-content/60">Tidak ada.</div>@endforelse</div></div>
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4 text-sm"><div class="font-semibold">Terakhir dibayar</div>@forelse($paid as $p)<div class="flex justify-between border-t border-base-200 py-1.5"><span>{{ $p->doctor_name }} · {{ $p->item_description }}</span><span>{{ $rp($p->amount) }}</span></div>@empty<div class="text-base-content/60">Belum ada.</div>@endforelse</div></div>
</div>
@endsection
