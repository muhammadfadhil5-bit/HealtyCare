@extends('layouts.app')
@section('title', 'Penyesuaian Stok')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Penyesuaian Stok" subtitle="Stok tidak dapat diubah langsung. Penyesuaian disetujui Finance dan dicatat sebagai baris baru." />
@php $st = ['pending' => 'Diajukan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']; $src = ['manual' => 'Manual', 'opname' => 'Opname', 'transit_loss' => 'Hilang di pengiriman']; @endphp
@can('warehouse.manage')
<form method="POST" action="{{ route('warehouse.adjustments.store') }}" class="bg-base-100 rounded-xl shadow p-4 mb-6 grid grid-cols-1 md:grid-cols-5 gap-2 text-sm">@csrf<div class="md:col-span-5 font-semibold text-base">Ajukan penyesuaian (+ masuk / − keluar)</div>
    <select name="item_id" class="select select-bordered select-sm w-full">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <input name="batch_no" placeholder="No. batch" required class="input input-bordered input-sm w-full"><input type="number" step="0.01" name="qty" placeholder="Jumlah ±" required class="input input-bordered input-sm w-full">
    <input name="reason" placeholder="Alasan" required class="input input-bordered input-sm w-full"><button class="btn btn-primary btn-sm">Ajukan</button></form>
@endcan
<div class="bg-base-100 rounded-xl shadow p-4 text-sm">@forelse($rows as $a)<div class="border-t py-2 flex flex-wrap items-center gap-2"><span class="flex-1">{{ $a->number }} · {{ $src[$a->source] ?? $a->source }} · {{ $itemNames[$a->item_id] ?? '' }} · batch {{ $a->batch_no }} · <b>{{ $a->qty > 0 ? '+' : '' }}{{ (float) $a->qty }}</b> · Rp{{ number_format($a->value, 0, ',', '.') }} · {{ $a->reason }} <span class="badge badge-sm">{{ $st[$a->status] ?? $a->status }}</span></span>
    @if($a->status === 'pending')@can('warehouse.adjust.approve')<form method="POST" action="{{ route('warehouse.adjustments.decide', $a->id) }}" class="flex gap-1">@csrf<button name="decision" value="approve" class="btn btn-primary btn-xs">Setujui</button><button name="decision" value="reject" class="btn btn-outline btn-xs">Tolak</button></form>@endcan @endif</div>
@empty<div class="text-base-content/65">Belum ada penyesuaian.</div>@endforelse</div>
@endsection
