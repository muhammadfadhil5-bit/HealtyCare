@extends('layouts.app')
@section('title', 'Stok Pusat')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Stok Pusat" subtitle="Saldo per batch (FEFO). Batch sisa < 30 hari tidak bisa didistribusikan." />
@if($expiring)<div class="bg-warning/10 border border-warning/50 rounded-xl p-4 mb-6 text-sm"><div class="font-semibold mb-2">Kedaluwarsa dalam 90 hari</div>
    @foreach($expiring as $e)<div class="border-t py-1 {{ $e['red'] ? 'text-error font-semibold' : '' }}">{{ $e['item'] }} · batch {{ $e['batch_no'] }} · ED {{ $e['expiry'] }} · {{ $e['qty'] }}</div>@endforeach</div>@endif
<div class="table-wrap rounded-xl bg-base-100 shadow mb-6"><table class="table table-zebra text-sm"><thead><tr><th>Barang</th><th>Stok pusat</th><th>Batch</th></tr></thead>
    @foreach($stock as $r)<tr><td class="font-medium">{{ $r['item']->name }}</td><td class="tabular-nums {{ (float) $r['balance'] <= 0 ? 'text-base-content/50' : 'font-semibold' }}">{{ \App\Core\Inventory\WarehouseService::fmt((float) $r['balance']) }}</td><td>@forelse($r['batches'] as $b)<span class="badge badge-sm badge-ghost mr-1 whitespace-nowrap">{{ $b['batch_no'] }} · ED {{ $b['expiry'] }} · {{ $b['qty'] }}</span>@empty<span class="text-base-content/50">—</span>@endforelse</td></tr>@endforeach</table></div>
@can('supplier.return.request')
<form method="POST" action="{{ route('warehouse.supplier-returns.store') }}" class="bg-base-100 rounded-xl shadow p-4 grid grid-cols-1 md:grid-cols-5 gap-2 text-sm">@csrf<div class="md:col-span-5 font-semibold text-base">Ajukan retur ke supplier</div>
    <select name="item_id" class="select select-bordered select-sm w-full">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <input name="batch_no" placeholder="No. batch" required class="input input-bordered input-sm w-full"><input type="number" step="0.01" name="qty" placeholder="Jumlah" required class="input input-bordered input-sm w-full">
    <input name="reason" placeholder="Alasan" required class="input input-bordered input-sm w-full"><button class="btn btn-outline btn-sm">Ajukan retur</button></form>
@endcan
@endsection
