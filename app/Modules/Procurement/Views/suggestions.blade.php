@extends('layouts.app')
@section('title', 'Saran Pengadaan')
@section('content')
@php $st = \App\Core\Procurement\ProcurementService::STATUS; @endphp
<x-page-header title="Saran Pengadaan" subtitle="Stok pusat + outlet + PO terbuka dibanding titik pesan ulang. Jumlah saran = stok maks − stok − PO terbuka.">
    @can('procurement.manage')<form method="POST" action="{{ route('procurement.suggest.run') }}">@csrf<button class="btn btn-primary btn-sm">Jadikan draf PO</button></form>@endcan</x-page-header>
@include('procurement::_back')
@if($stale->isNotEmpty())<div class="alert alert-warning mb-4">Stok outlet belum sinkron lebih dari 24 jam: {{ $stale->pluck('name')->implode(', ') }}. Saran memakai stok terakhir yang sudah masuk.</div>@endif
<div class="mb-6 overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>Barang</th><th class="text-right">Stok total</th><th class="text-right">PO terbuka</th><th class="text-right">Titik pesan ulang</th><th class="text-right">Maks</th><th class="text-right">Saran</th><th>Supplier utama</th></tr></thead>
@forelse($rows as $r)<tr><td>{{ $items[$r['item_id']] ?? '' }}</td><td class="text-right">{{ $r['stock'] + 0 }}</td><td class="text-right">{{ $r['open'] + 0 }}</td><td class="text-right">{{ $r['reorder_point'] + 0 }}</td><td class="text-right">{{ $r['max'] + 0 }}</td>
    <td class="text-right font-semibold">{{ $r['qty'] + 0 }}</td><td>{{ $suppliers[$r['supplier_id']] ?? 'Belum ada kontrak' }}</td></tr>
@empty<tr><td colspan="7" class="text-base-content/65">Tidak ada barang di bawah titik pesan ulang.</td></tr>@endforelse</table></div>
<h2 class="mb-2 font-semibold">Draf PO dari saran</h2>
@forelse($drafts as $po)<div class="text-sm"><a class="link" href="{{ route('procurement.po.show', $po->id) }}">{{ $po->po_no }}</a> · {{ $suppliers[$po->supplier_id] ?? '' }} · Rp{{ number_format($po->total, 0, ',', '.') }}</div>@empty<div class="text-sm text-base-content/65">Belum ada.</div>@endforelse
@endsection
