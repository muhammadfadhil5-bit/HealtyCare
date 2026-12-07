@extends('layouts.app')
@section('title', 'Buat PO')
@section('content')
<x-page-header title="Buat PO" subtitle="Harga kosong = harga kontrak yang berlaku. Harga yang berbeda dari kontrak perlu persetujuan Finance." />
@include('procurement::_back')
<form method="POST" action="{{ route('procurement.po.store') }}" class="rounded-xl bg-base-100 p-4 text-sm shadow">@csrf
    <div class="mb-3 grid grid-cols-1 gap-2 md:grid-cols-2">
        <select name="supplier_id" required class="select select-bordered select-sm"><option value="">Supplier…</option>@foreach($suppliers as $id => $n)<option value="{{ $id }}" @selected(old('supplier_id') === $id)>{{ $n }}</option>@endforeach</select>
        <input name="notes" placeholder="Catatan" class="input input-bordered input-sm"></div>
    <div class="mb-1 grid grid-cols-12 gap-2 text-xs text-base-content/65"><span class="col-span-5">Barang (atau uraian non-medis)</span><span class="col-span-3">Uraian</span><span class="col-span-2">Jumlah</span><span class="col-span-2">Harga (kosong = kontrak)</span></div>
    @php $rows = $prs->map(fn ($r) => ['item_id' => $r->item_id, 'description' => $r->description, 'qty' => $r->qty, 'request_id' => $r->id])->concat(array_fill(0, max(3, 6 - $prs->count()), [])); @endphp
    @foreach($rows as $i => $r)
    <div class="mb-2 grid grid-cols-12 gap-2">
        <select name="lines[{{ $i }}][item_id]" class="select select-bordered select-sm col-span-5"><option value="">—</option>@foreach($items as $id => $n)<option value="{{ $id }}" @selected(($r['item_id'] ?? null) === $id)>{{ $n }}</option>@endforeach</select>
        <input name="lines[{{ $i }}][description]" value="{{ $r['description'] ?? '' }}" class="input input-bordered input-sm col-span-3">
        <input name="lines[{{ $i }}][qty]" type="number" step="0.01" value="{{ $r['qty'] ?? '' }}" class="input input-bordered input-sm col-span-2">
        <input name="lines[{{ $i }}][unit_price]" type="number" step="0.01" class="input input-bordered input-sm col-span-2">
        @if(! empty($r['request_id']))<input type="hidden" name="lines[{{ $i }}][request_id]" value="{{ $r['request_id'] }}">@endif
    </div>@endforeach
    <button class="btn btn-primary btn-sm mt-2">Simpan draf PO</button></form>
@endsection
