@extends('layouts.app')
@section('title', 'Terima PO')
@section('content')
<x-page-header :title="'Terima PO '.$po->po_no" :subtitle="$supplier.' · '.$po->order_date.' · Jumlah dan harga harus sama dengan PO; kalau berbeda, penerimaan ditolak.'" />
<div class="mb-4"><a href="{{ route('warehouse.index') }}" class="btn btn-ghost btn-sm -ml-2">← Kembali ke Gudang Pusat</a></div>
@if($frozen ?? null)<div class="alert alert-error mb-4 font-semibold">Gudang sedang opname — transaksi stok ditunda sampai opname selesai.</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('warehouse.po.receive', $po->id) }}" class="max-w-5xl rounded-xl bg-base-100 p-4 text-sm shadow">@csrf
    <div class="mb-1 grid grid-cols-12 gap-2 text-xs text-base-content/65"><span class="col-span-4">Barang (dipesan @ harga)</span><span class="col-span-2">Diterima</span><span class="col-span-2">Harga faktur</span><span class="col-span-2">Batch</span><span class="col-span-2">Kedaluwarsa</span></div>
    @foreach($lines as $l)<div class="mb-2 grid grid-cols-12 items-center gap-2"><span class="col-span-4">{{ $itemNames[$l->item_id] ?? $l->description }} ({{ $l->qty + 0 }} @ {{ number_format($l->unit_price, 0, ',', '.') }})</span>
        <input type="number" step="0.01" name="lines[{{ $l->id }}][qty]" value="{{ old('lines.'.$l->id.'.qty', $l->qty + 0) }}" class="input input-bordered input-sm col-span-2">
        <input type="number" step="0.01" name="lines[{{ $l->id }}][unit_price]" value="{{ old('lines.'.$l->id.'.unit_price', $l->unit_price + 0) }}" class="input input-bordered input-sm col-span-2">
        <input name="lines[{{ $l->id }}][batch_no]" @if($l->item_id) required @endif class="input input-bordered input-sm col-span-2"><input type="date" name="lines[{{ $l->id }}][expiry]" @if($l->item_id) required @endif class="input input-bordered input-sm col-span-2"></div>@endforeach
    <input name="invoice_no" placeholder="No. faktur supplier" class="input input-bordered input-sm mt-2 w-64">
    <button class="btn btn-primary btn-sm mt-2">Terima ke Gudang Pusat</button></form>
@endsection
