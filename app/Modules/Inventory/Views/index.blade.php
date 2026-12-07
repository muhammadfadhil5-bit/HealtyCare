@extends('layouts.app')
@section('title', 'Stok')
@section('content')
<div class="flex items-center justify-between mb-4"><h1 class="text-2xl font-semibold">Stok & Inventori</h1>
    <div class="flex gap-2 text-sm"><a class="border rounded-lg px-3 py-1.5 btn btn-outline" href="{{ route('entity.index', 'stock_requests') }}">Permintaan ke pusat</a><a class="border rounded-lg px-3 py-1.5 btn btn-outline" href="{{ route('entity.index', 'stock_opnames') }}">Stok opname</a><a class="border rounded-lg px-3 py-1.5 btn btn-outline" href="{{ route('entity.index', 'stock_returns') }}">Riwayat retur</a></div></div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@if($incoming->isNotEmpty())
<div class="bg-warning/10 border border-warning/50 rounded-xl p-4 mb-4 text-sm"><div class="font-semibold mb-2">Kiriman dari Gudang Pusat menunggu diterima</div>
    @foreach($incoming as $d)<form method="POST" action="{{ route('stock.receive', $d->id) }}" class="flex items-center gap-3 border-t py-1.5">@csrf<span class="flex-1">{{ $d->dist_no }} · {{ $itemNames[$d->item_id] ?? $d->item_id }} · {{ $d->qty }} · batch {{ $d->batch_no }} · exp {{ $d->expiry }}@if($d->courier) · {{ $d->courier }} / {{ $d->tracking_no }}@endif</span><input type="number" step="0.01" min="0" name="received_qty" value="{{ $d->qty }}" class="input input-bordered input-xs w-20" aria-label="Diterima"><input type="number" step="0.01" min="0" name="damaged_qty" value="0" class="input input-bordered input-xs w-16" aria-label="Rusak"><input name="diff_note" placeholder="Catatan selisih" class="input input-bordered input-xs w-32"><button class="bg-primary text-base-100 rounded-lg px-3 py-1 btn">Terima</button></form>@endforeach</div>
@endif
<div class="bg-base-100 rounded-xl shadow overflow-x-auto mb-6"><table class="w-full text-sm table">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Barang</th><th>Stok</th><th>Min</th><th>Batch (kedaluwarsa)</th></tr></thead>
    @forelse($rows as $r)
        <tr class="border-t"><td class="p-3">{{ $r['item']->name }}</td><td class="{{ $r['low'] ? 'text-error font-semibold' : '' }}">{{ $r['balance'] }}</td><td>{{ $r['item']->min_stock }}</td>
            <td>@foreach($r['batches'] as $b)<span class="inline-block mr-2 {{ $b['expiry'] && $b['expiry'] < $soon ? 'text-error' : '' }}">{{ $b['batch_no'] }} ({{ $b['expiry'] ? \Illuminate\Support\Carbon::parse($b['expiry'])->format('M Y') : '-' }}): {{ $b['qty'] }}</span>@endforeach</td></tr>
    @empty
        <tr><td class="p-4 text-base-content/65" colspan="4">Belum ada master barang. Jalankan <code>php artisan erp:sync-pull</code>.</td></tr>
    @endforelse
</table></div>
<form method="POST" action="{{ route('stock.return') }}" class="bg-base-100 rounded-xl shadow p-4 text-sm grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-2 max-w-4xl">@csrf
    <div class="col-span-1 md:col-span-2 lg:col-span-5 font-semibold">Retur ke Gudang Pusat</div>
    <select name="item_id" class="border rounded-lg px-2 py-1.5">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <input name="batch_no" placeholder="No. batch" class="border rounded-lg px-2 py-1.5" required><input type="number" step="0.01" name="qty" placeholder="Jumlah" class="border rounded-lg px-2 py-1.5" required>
    <input name="reason" placeholder="Alasan" class="border rounded-lg px-2 py-1.5" required><button class="border rounded-lg btn">Kirim retur</button>
</form>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mt-6 text-sm">
    @if($pendingOpnames->isNotEmpty())<div class="bg-warning/10 border border-warning/50 rounded-xl p-4 lg:col-span-2"><div class="font-semibold mb-1">Opname menunggu persetujuan Admin Outlet</div>
        @foreach($pendingOpnames as $o)<div class="border-t py-1 flex items-center gap-2"><span class="flex-1">{{ $itemNames[$o->item_id] ?? '' }} · batch {{ $o->batch_no }} · sistem {{ $o->system_qty }} → fisik {{ $o->actual_qty }}</span>@can('inventory.opname.approve')<form method="POST" action="{{ route('stock.opname.decide', $o->id) }}" class="flex gap-1">@csrf<button name="decision" value="approve" class="btn btn-primary btn-xs">Setujui</button><button name="decision" value="reject" class="btn btn-outline btn-xs">Tolak</button></form>@endcan</div>@endforeach</div>@endif
    <form method="POST" action="{{ route('stock.opname') }}" class="bg-base-100 rounded-xl shadow p-4 grid grid-cols-1 md:grid-cols-2 gap-2">@csrf<div class="col-span-1 md:col-span-2 font-semibold">Stok opname (per batch)</div>
        <select name="item_id" class="border rounded-lg px-2 py-1.5 col-span-1 md:col-span-2">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
        <input name="batch_no" placeholder="No. batch" class="border rounded-lg px-2 py-1.5" required><input type="number" step="0.01" name="actual_qty" placeholder="Stok fisik" class="border rounded-lg px-2 py-1.5" required>
        <input name="notes" placeholder="Catatan" class="border rounded-lg px-2 py-1.5 col-span-1 md:col-span-2"><button class="bg-primary text-base-100 rounded-lg py-1.5 col-span-1 md:col-span-2 btn">Terapkan selisih</button></form>
    <form method="POST" action="{{ route('stock.request') }}" class="bg-base-100 rounded-xl shadow p-4 grid grid-cols-1 md:grid-cols-2 gap-2">@csrf<div class="col-span-1 md:col-span-2 font-semibold">Minta barang ke Gudang Pusat</div>
        <select name="item_id" class="border rounded-lg px-2 py-1.5 col-span-1 md:col-span-2">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
        <input type="number" step="0.01" name="qty" placeholder="Jumlah" class="border rounded-lg px-2 py-1.5" required><input name="notes" placeholder="Catatan" class="border rounded-lg px-2 py-1.5"><button class="bg-primary text-base-100 rounded-lg py-1.5 col-span-1 md:col-span-2 btn">Kirim permintaan</button></form>
</div>
@endsection
