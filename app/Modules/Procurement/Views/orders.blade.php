@extends('layouts.app')
@section('title', 'PO')
@section('content')
@php $st = \App\Core\Procurement\ProcurementService::STATUS; $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.'); @endphp
<x-page-header title="Purchase Order" subtitle="Satu PO untuk satu supplier. Harga mengikuti kontrak.">@can('procurement.manage')<a href="{{ route('procurement.po.create') }}" class="btn btn-primary btn-sm">Buat PO</a>@endcan</x-page-header>
@include('procurement::_back')
<div class="mb-3 flex flex-wrap gap-1 text-sm"><a href="{{ route('procurement.po.index') }}" class="btn btn-xs {{ $status ? 'btn-ghost' : 'btn-primary' }}">Semua</a>
    @foreach($st as $k => $l)<a href="{{ route('procurement.po.index', ['status' => $k]) }}" class="btn btn-xs {{ $status === $k ? 'btn-primary' : 'btn-ghost' }}">{{ $l }}</a>@endforeach</div>
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>No. PO</th><th>Supplier</th><th>Tanggal</th><th class="text-right">Total</th><th>Status</th><th></th></tr></thead>
@forelse($pos as $po)<tr><td>{{ $po->po_no }}@if($po->source === 'suggestion')<span class="badge badge-ghost badge-xs ml-1">saran</span>@endif</td><td>{{ $suppliers[$po->supplier_id] ?? '' }}</td><td>{{ $po->order_date }}</td>
    <td class="text-right">{{ $rp($po->total) }}</td><td><span class="badge badge-sm">{{ $st[$po->status] ?? $po->status }}</span>@if($po->off_contract)<span class="badge badge-warning badge-sm ml-1">di luar kontrak</span>@endif</td>
    <td><a class="link link-primary" href="{{ route('procurement.po.show', $po->id) }}">Buka</a></td></tr>
@empty<tr><td colspan="6" class="text-base-content/65">Belum ada PO.</td></tr>@endforelse</table></div>
@endsection
