@extends('layouts.app')
@section('title', 'Gudang Pusat')
@section('content')
<x-page-header title="Gudang Pusat" subtitle="Terima barang dari supplier, kirim ke outlet, dan pantau stok pusat." />
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6 text-sm">
    <form method="POST" action="{{ route('warehouse.receive') }}" class="bg-base-100 rounded-xl shadow p-4 grid grid-cols-1 md:grid-cols-2 gap-2">@csrf<div class="col-span-1 md:col-span-2 font-semibold text-base">Terima barang dari supplier</div>
        <select name="item_id" class="select select-bordered select-sm w-full col-span-1 md:col-span-2">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
        <input type="number" step="0.01" name="qty" placeholder="Jumlah" class="input input-bordered input-sm w-full" required><input name="batch_no" placeholder="No. batch" class="input input-bordered input-sm w-full" required>
        <input type="date" name="expiry" class="input input-bordered input-sm w-full" required><input name="note" placeholder="No. PO / catatan" class="input input-bordered input-sm w-full"><button class="btn btn-primary btn-sm col-span-1 md:col-span-2">Terima</button></form>
    <form method="POST" action="{{ route('warehouse.distribute') }}" class="bg-base-100 rounded-xl shadow p-4 grid grid-cols-1 md:grid-cols-2 gap-2">@csrf<div class="col-span-1 md:col-span-2 font-semibold text-base">Kirim ke outlet</div>
        <select name="outlet_id" class="select select-bordered select-sm w-full col-span-1 md:col-span-2">@foreach($outlets as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
        <select name="item_id" class="select select-bordered select-sm w-full">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select><input type="number" step="0.01" name="qty" placeholder="Jumlah" class="input input-bordered input-sm w-full" required>
        <input name="notes" placeholder="Catatan" class="input input-bordered input-sm w-full col-span-1 md:col-span-2"><button class="btn btn-primary btn-sm col-span-1 md:col-span-2">Kirim (FEFO)</button></form>
</div>
@if($pos->isNotEmpty())<div class="bg-base-100 rounded-xl shadow p-4 mb-6 text-sm"><div class="font-semibold mb-2">PO menunggu diterima</div>@foreach($pos as $po)<div class="border-t py-1.5 flex justify-between"><span>{{ $po->po_no }} · {{ $supplierNames[$po->supplier_id] ?? '' }} · {{ $po->order_date }}</span><a class="text-primary" href="{{ route('warehouse.po', $po->id) }}">Terima</a></div>@endforeach</div>@endif
@if($returns->isNotEmpty())<div class="bg-warning/10 border border-warning/50 rounded-xl p-4 mb-6 text-sm"><div class="font-semibold mb-2">Retur dari outlet</div>
    @foreach($returns as $r)<form method="POST" action="{{ route('warehouse.returns.accept', $r->id) }}" class="flex items-center gap-3 border-t py-1.5">@csrf<span class="flex-1">{{ $outletNames[$r->outlet_id] ?? '' }} · {{ $itemNames[$r->item_id] ?? '' }} · {{ $r->qty }} · batch {{ $r->batch_no }} · {{ $r->reason }}</span><button class="btn btn-outline btn-sm">Terima retur</button></form>@endforeach</div>@endif
<div class="table-wrap rounded-xl bg-base-100 shadow mb-6"><table class="table table-zebra text-sm"><thead><tr><th>Barang</th><th>Stok pusat</th><th>Batch</th></tr></thead>
    @foreach($stock as $r)<tr><td class="font-medium">{{ $r['item']->name }}</td><td class="tabular-nums {{ (float) $r['balance'] <= 0 ? 'text-base-content/50' : 'font-semibold' }}">{{ rtrim(rtrim(number_format((float) $r['balance'], 2, ',', '.'), '0'), ',') }}</td><td>@forelse($r['batches'] as $b)<span class="badge badge-sm badge-ghost mr-1 whitespace-nowrap">{{ $b['batch_no'] }} · ED {{ $b['expiry'] }} · {{ $b['qty'] }}</span>@empty<span class="text-base-content/50">—</span>@endforelse</td></tr>@endforeach</table></div>
<div class="bg-base-100 rounded-xl shadow p-4 text-sm"><div class="font-semibold mb-2">Permintaan dari outlet</div>
    @forelse($requests as $q)<div class="border-t py-1.5">{{ $outletNames[$q->outlet_id] ?? '' }} · {{ $itemNames[$q->item_id] ?? '' }} · {{ $q->qty }} · {{ $q->status }}@if($q->status === 'requested')<form method="POST" action="{{ route('warehouse.requests.fulfill', $q->id) }}" class="inline ml-2">@csrf<button class="btn btn-outline btn-xs">Penuhi</button></form>@endif</div>@empty<div class="text-base-content/65">Tidak ada permintaan.</div>@endforelse</div>
@endsection
