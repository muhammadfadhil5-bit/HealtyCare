@extends('layouts.app')
@section('title', 'Stok Gabungan')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Stok Gabungan" subtitle="Stok pusat dan semua outlet. Angka outlet berasal dari sinkron terakhir." />
<div class="table-wrap rounded-xl bg-base-100 shadow"><table class="table table-zebra text-sm"><thead><tr><th>Barang</th><th>Pusat</th>
    @foreach($cols as $o)<th>{{ $o->name }}<div class="text-xs font-normal {{ ! $o->last_seen_at || $o->last_seen_at < $stale ? 'text-error' : 'text-base-content/60' }}">sinkron {{ $o->last_seen_at ? \Illuminate\Support\Carbon::parse($o->last_seen_at)->diffForHumans() : 'belum pernah' }}</div></th>@endforeach<th>Total</th></tr></thead>
    @foreach($items as $i)@php $c = \App\Core\Inventory\StockService::balance(null, $i->id); $per = $cols->map(fn ($o) => \App\Core\Inventory\StockService::balance($o->id, $i->id)); @endphp
    <tr><td class="font-medium">{{ $i->name }}</td><td class="tabular-nums">{{ $c }}</td>@foreach($per as $v)<td class="tabular-nums">{{ $v }}</td>@endforeach<td class="tabular-nums font-semibold">{{ $c + $per->sum() }}</td></tr>@endforeach</table></div>
@endsection
