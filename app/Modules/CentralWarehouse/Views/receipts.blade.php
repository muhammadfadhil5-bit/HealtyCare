@extends('layouts.app')
@section('title', 'Penerimaan PO')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Penerimaan PO" subtitle="Barang supplier hanya masuk lewat PO berstatus Dipesan." />
<div class="bg-base-100 rounded-xl shadow p-4 text-sm">@forelse($pos as $po)<div class="border-t py-1.5 flex justify-between"><span>{{ $po->po_no }} · {{ $supplierNames[$po->supplier_id] ?? '' }} · {{ $po->order_date }}</span><a class="text-primary" href="{{ route('warehouse.po', $po->id) }}">Terima</a></div>@empty<div class="text-base-content/65">Tidak ada PO menunggu diterima.</div>@endforelse</div>
@endsection
