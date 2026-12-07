@extends('layouts.app')
@section('title', 'Riwayat Pembayaran')
@section('content')
@php $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.'); @endphp
@include('billing::cashier._nav', ['title' => 'Riwayat Pembayaran'])
<form method="GET" class="mb-3"><label class="sr-only" for="hd">Tanggal</label><input id="hd" type="date" name="date" value="{{ request('date', today()->toDateString()) }}" onchange="this.form.submit()" class="input input-bordered input-sm min-h-11"></form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Waktu</th><th>Kwitansi</th><th>Pasien</th><th>Pembayaran</th><th class="text-right">Total</th><th></th></tr></thead>
    <tbody>@forelse($groups as $no => $ps)@php $f = $ps->first(); @endphp
        <tr><td>{{ $f->paid_at->format('H.i') }}</td><td class="font-mono">{{ $no ?: '—' }}</td><td>{{ $f->invoice?->visit?->patient?->name }}</td>
            <td>@foreach($ps as $x)<div>{{ $x->payer_note }} · {{ config("erp.payment_methods.{$x->method}", $x->method) }}@if($x->status !== 'accepted') <span class="badge badge-sm {{ $x->status === 'voided' ? 'badge-error' : 'badge-warning' }}">{{ $x->status === 'voided' ? 'Di-void' : 'Menunggu void' }}</span>@endif</div>@endforeach</td>
            <td class="text-right tabular-nums">{{ $rp($ps->sum('amount')) }}</td>
            <td class="text-right whitespace-nowrap">@if($no)<a target="_blank" class="btn btn-sm btn-ghost" href="{{ route('billing.receipt', [$f->invoice, 'no' => $no]) }}">Cetak Ulang</a>@endif <a class="btn btn-sm btn-ghost" href="{{ route('billing.show', $f->invoice) }}" title="Lihat tagihan" aria-label="Lihat tagihan"><x-menu-icon name="eye" /><span class="sr-only">Lihat tagihan</span></a></td></tr>
    @empty<tr><td colspan="6" class="text-base-content/65">Belum ada pembayaran.</td></tr>@endforelse</tbody>
</table></div>
@endsection
