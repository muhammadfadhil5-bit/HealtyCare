@extends('layouts.app')
@section('title', 'Terima PO')
@section('content')
<h1 class="text-2xl font-semibold mb-1">PO {{ $po->po_no }}</h1><div class="text-sm text-base-content/65 mb-4">{{ $supplier }} · {{ $po->order_date }} · {{ $po->status }}</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('warehouse.po.receive', $po->id) }}" class="bg-base-100 rounded-xl shadow p-4 text-sm max-w-4xl">@csrf
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-2 text-xs text-base-content/65 mb-1"><span class="col-span-1 md:col-span-2">Barang (dipesan)</span><span>Diterima</span><span>Batch</span><span>Kedaluwarsa</span></div>
    @foreach($lines as $l)<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-2 mb-2 items-center"><span class="col-span-1 md:col-span-2">{{ $itemNames[$l->item_id] ?? '' }} ({{ $l->qty }})</span>
        <input type="number" step="0.01" name="lines[{{ $l->id }}][qty]" value="{{ $l->qty }}" class="border rounded-lg px-2 py-1.5"><input name="lines[{{ $l->id }}][batch_no]" class="border rounded-lg px-2 py-1.5"><input type="date" name="lines[{{ $l->id }}][expiry]" class="border rounded-lg px-2 py-1.5"></div>@endforeach
    <button class="bg-primary text-base-100 rounded-lg px-4 py-2 mt-2 btn">Terima ke Gudang Pusat</button></form>
@endsection
