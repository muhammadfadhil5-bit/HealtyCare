@extends('layouts.app')
@section('title', 'Setoran Kasir')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
@php $st = ['waiting' => ['Menunggu', 'badge-warning'], 'pending_approval' => ['Menunggu persetujuan', 'badge-info'], 'received' => ['Diterima', 'badge-success']]; @endphp
<x-page-header title="Setoran kasir" subtitle="Uang tunai yang disetor outlet ke bank. Cocokkan dengan mutasi bank, isi nominal yang benar-benar masuk, lalu Terima. Selisih di atas {{ $rp(config('erp.finance.deposit_diff_limit')) }} perlu persetujuan Owner." />
@include('finance::_tabs')
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
    <thead><tr><th>Tanggal</th><th>Outlet</th><th>Kasir</th><th class="text-right">Nominal setor</th><th class="text-right">Diterima bank</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($rows as $d)@php $s = $st[$d->finance_status ?? 'waiting']; @endphp<tr>
        <td>{{ $d->business_date?->format('d/m/Y') }}</td><td>{{ $outletNames[$d->outlet_id] ?? '—' }}</td><td>{{ $d->cashier?->name }}</td>
        <td class="text-right">{{ $rp($d->actual) }}</td><td class="text-right">{{ $d->bank_amount !== null ? $rp($d->bank_amount) : '—' }}@if($d->diff_reason)<div class="text-xs text-base-content/60">{{ $d->diff_reason }}</div>@endif</td>
        <td><span class="badge badge-sm {{ $s[1] }}">{{ $s[0] }}</span></td>
        <td>@if($isFinance && ($d->finance_status ?? 'waiting') === 'waiting')
            <form method="POST" action="{{ route('finance.deposits.receive', $d) }}" class="flex flex-wrap items-center gap-1">@csrf
                <input type="number" name="bank_amount" value="{{ (float) $d->actual }}" class="input input-bordered input-sm w-32" aria-label="Nominal diterima di bank">
                <input name="reason" placeholder="Alasan selisih" class="input input-bordered input-sm w-40" aria-label="Alasan selisih">
                <button class="btn btn-sm btn-primary min-h-11 sm:min-h-0">Terima</button></form>@endif</td></tr>
    @empty<tr><td colspan="7" class="text-center text-base-content/60">Belum ada setoran dari outlet.</td></tr>@endforelse</tbody>
</table></div>
@endsection
