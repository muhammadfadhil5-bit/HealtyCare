@extends('layouts.app')
@section('title', 'Retur & Karantina')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Retur & Karantina" subtitle="Retur outlet masuk Karantina (tidak bisa didistribusikan) lalu diputuskan." />
<div class="bg-base-100 rounded-xl shadow p-4 mb-6 text-sm"><div class="font-semibold mb-2">Retur dari outlet</div>
@forelse($returns as $r)<div class="border-t py-2 flex flex-wrap items-center gap-2"><span class="flex-1">{{ $outletNames[$r->outlet_id] ?? '' }} · {{ $itemNames[$r->item_id] ?? '' }} · {{ $r->qty }} · batch {{ $r->batch_no }} · {{ $r->reason }} <span class="badge badge-sm">{{ $r->status === 'returned' ? 'Dikirim ke pusat' : 'Karantina' }}</span></span>
    @can('warehouse.manage')@if($r->status === 'returned')<form method="POST" action="{{ route('warehouse.returns.accept', $r->id) }}">@csrf<button class="btn btn-outline btn-xs">Terima ke karantina</button></form>
    @else<form method="POST" action="{{ route('warehouse.returns.decide', $r->id) }}" class="flex gap-1">@csrf<select name="decision" class="select select-bordered select-xs"><option value="restock">Masuk stok</option><option value="supplier">Retur ke supplier</option><option value="disposal">Musnah</option></select><button class="btn btn-primary btn-xs">Putuskan</button></form>@endif @endcan</div>
@empty<div class="text-base-content/65">Tidak ada retur menunggu.</div>@endforelse</div>
<div class="bg-base-100 rounded-xl shadow p-4 text-sm"><div class="font-semibold mb-2">Isi karantina</div>
@forelse($quarantine as $q)<div class="border-t py-1">{{ $q['item']->name }} · @foreach($q['batches'] as $b)<span class="badge badge-sm badge-ghost mr-1">{{ $b['batch_no'] }} · ED {{ $b['expiry'] }} · {{ $b['qty'] }}</span>@endforeach</div>@empty<div class="text-base-content/65">Karantina kosong.</div>@endforelse</div>
@endsection
