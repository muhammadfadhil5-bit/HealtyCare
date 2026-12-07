@extends('layouts.app')
@section('title', 'Transfer Antar Outlet')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Transfer Antar Outlet" subtitle="Barang dari outlet asal dikirim ke pusat dulu, lalu ke outlet tujuan, dalam satu nomor mutasi." />
@php $st = config('entities.stock_transfers.fields.status.o', []); $next = ['approved' => 'Outlet asal kirim ke pusat', 'to_central' => 'Terima di pusat', 'at_central' => 'Kirim ke tujuan']; @endphp
@can('warehouse.manage')
<form method="POST" action="{{ route('warehouse.transfers.store') }}" class="bg-base-100 rounded-xl shadow p-4 mb-6 grid grid-cols-1 md:grid-cols-5 gap-2 text-sm">@csrf<div class="md:col-span-5 font-semibold text-base">Ajukan transfer</div>
    <select name="outlet_id" class="select select-bordered select-sm w-full" aria-label="Outlet asal">@foreach($outlets as $o)<option value="{{ $o->id }}">Dari {{ $o->name }}</option>@endforeach</select>
    <select name="to_outlet_id" class="select select-bordered select-sm w-full" aria-label="Outlet tujuan">@foreach($outlets as $o)<option value="{{ $o->id }}">Ke {{ $o->name }}</option>@endforeach</select>
    <select name="item_id" class="select select-bordered select-sm w-full">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <input type="number" step="0.01" name="qty" placeholder="Jumlah" required class="input input-bordered input-sm w-full"><button class="btn btn-primary btn-sm">Ajukan</button></form>
@endcan
<div class="bg-base-100 rounded-xl shadow p-4 text-sm">@forelse($rows as $t)<div class="border-t py-2 flex flex-wrap items-center gap-2"><span class="flex-1">{{ $t->transfer_no }} · {{ $outletNames[$t->outlet_id] ?? '' }} → {{ $outletNames[$t->to_outlet_id] ?? '' }} · {{ $itemNames[$t->item_id] ?? '' }} · {{ $t->qty }} <span class="badge badge-sm">{{ $st[$t->status] ?? $t->status }}</span></span>
    @if($t->status === 'requested')@can('warehouse.transfer.approve')<form method="POST" action="{{ route('warehouse.transfers.decide', $t->id) }}" class="flex gap-1">@csrf<button name="decision" value="approve" class="btn btn-primary btn-xs">Setujui</button><button name="decision" value="reject" class="btn btn-outline btn-xs">Tolak</button></form>@endcan @endif
    @if(isset($next[$t->status]))@can('warehouse.manage')<form method="POST" action="{{ route('warehouse.transfers.advance', $t->id) }}">@csrf<button class="btn btn-outline btn-xs">{{ $next[$t->status] }}</button></form>@endcan @endif
    @if(in_array($t->status, ['to_target', 'done']))<a href="{{ route('warehouse.print', $t->transfer_no) }}" class="text-primary">Cetak mutasi</a>@endif</div>
@empty<div class="text-base-content/65">Belum ada transfer.</div>@endforelse</div>
@endsection
