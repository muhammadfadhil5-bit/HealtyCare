@extends('layouts.app')
@section('title', 'Hutang')
@section('content')
@php $rp = fn ($v) => ((float) $v < 0 ? '−' : '').'Rp'.number_format(abs((float) $v), 0, ',', '.'); $isFinance = auth()->user()->role !== 'owner' && auth()->user()->can('finance.manage'); $isOwner = auth()->user()->role === 'owner'; @endphp
@php $badge = ['Lunas' => 'badge-success', 'Menunggu persetujuan' => 'badge-info', 'Lunas sebagian' => 'badge-info', 'Jatuh tempo' => 'badge-error', 'Belum jatuh tempo' => 'badge-outline']; @endphp
<x-page-header title="Hutang" subtitle="Tagihan supplier atas barang yang sudah diterima gudang pusat. Pembayaran di atas {{ $rp(config('erp.finance.payable_limit')) }} perlu persetujuan Owner." />
@include('finance::_tabs')
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm">
    <thead><tr><th>Supplier</th><th>Faktur / PO</th><th class="text-right">Nilai</th><th class="text-right">Sisa</th><th>Jatuh tempo</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($rows as $p)<tr>
        <td>{{ $p->supplier_name ?? '—' }}</td><td class="font-mono text-xs">{{ $p->number }}</td><td class="text-right">{{ $rp($p->amount) }}</td><td class="text-right">{{ $rp($p->rest) }}</td>
        <td>{{ \Illuminate\Support\Carbon::parse($p->due_date)->format('d/m/Y') }}</td><td><span class="badge badge-sm {{ $badge[$p->status] }}">{{ $p->status }}</span></td>
        <td>@if($isFinance && $p->rest > 0 && $p->status !== 'Menunggu persetujuan')<form method="POST" action="{{ route('finance.payables.pay', $p->id) }}" class="flex flex-wrap gap-1">@csrf
            <input type="number" name="amount" value="{{ $p->rest }}" class="input input-bordered input-sm w-32" aria-label="Nominal"><input type="date" name="date" value="{{ today()->toDateString() }}" class="input input-bordered input-sm" aria-label="Tanggal"><button class="btn btn-sm btn-primary">Bayar</button></form>@endif</td></tr>
    @empty<tr><td colspan="7" class="text-center text-base-content/60">Belum ada hutang supplier.</td></tr>@endforelse</tbody>
</table></div>
@endsection
