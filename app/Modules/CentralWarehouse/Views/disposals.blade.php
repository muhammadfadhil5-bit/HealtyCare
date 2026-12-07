@extends('layouts.app')
@section('title', 'Pemusnahan')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Pemusnahan" subtitle="Gudang mengajukan, Owner menyetujui, berita acara wajib sebelum selesai." />
@php $st = ['pending' => 'Diajukan', 'approved' => 'Disetujui Owner', 'done' => 'Selesai', 'rejected' => 'Ditolak']; @endphp
@can('warehouse.manage')
<form method="POST" action="{{ route('warehouse.disposals.store') }}" class="bg-base-100 rounded-xl shadow p-4 mb-6 grid grid-cols-1 md:grid-cols-6 gap-2 text-sm">@csrf<div class="md:col-span-6 font-semibold text-base">Ajukan pemusnahan (batch kedaluwarsa atau karantina)</div>
    <select name="item_id" class="select select-bordered select-sm w-full">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <input name="batch_no" placeholder="No. batch" required class="input input-bordered input-sm w-full"><input type="number" step="0.01" name="qty" placeholder="Jumlah" required class="input input-bordered input-sm w-full">
    <select name="location" class="select select-bordered select-sm w-full"><option value="">Stok (kedaluwarsa)</option><option value="quarantine">Karantina</option></select>
    <input name="reason" placeholder="Alasan" required class="input input-bordered input-sm w-full"><button class="btn btn-primary btn-sm">Ajukan</button></form>
@endcan
<div class="space-y-3 text-sm">@forelse($rows as $d)<div class="bg-base-100 rounded-xl shadow p-4"><div class="flex flex-wrap gap-2 items-center"><span class="flex-1">{{ $d->number }} · {{ $itemNames[$d->item_id] ?? '' }} · batch {{ $d->batch_no }} · {{ $d->qty }} · Rp{{ number_format($d->value, 0, ',', '.') }} · {{ $d->reason }} <span class="badge badge-sm">{{ $st[$d->status] ?? $d->status }}</span></span>
    @if($d->status === 'pending')@can('warehouse.disposal.approve')<form method="POST" action="{{ route('warehouse.disposals.decide', $d->id) }}" class="flex gap-1">@csrf<button name="decision" value="approve" class="btn btn-primary btn-xs">Setujui</button><button name="decision" value="reject" class="btn btn-outline btn-xs">Tolak</button></form>@endcan @endif</div>
    @if($d->status === 'approved')@can('warehouse.manage')<form method="POST" enctype="multipart/form-data" action="{{ route('warehouse.disposals.complete', $d->id) }}" class="grid grid-cols-1 md:grid-cols-5 gap-2 mt-2">@csrf<input type="file" name="ba_file" class="file-input file-input-bordered file-input-sm w-full" aria-label="Berita acara"><input type="date" name="ba_date" class="input input-bordered input-sm" aria-label="Tanggal"><input name="witnesses" placeholder="Saksi" class="input input-bordered input-sm"><input name="method" placeholder="Cara pemusnahan" class="input input-bordered input-sm"><button class="btn btn-primary btn-sm">Selesaikan</button></form>@endcan @endif
    @if($d->status === 'done')<div class="text-xs text-base-content/65 mt-1">BA {{ $d->ba_date }} · saksi {{ $d->witnesses }} · {{ $d->method }}</div>@endif</div>
@empty<div class="text-base-content/65">Belum ada pemusnahan.</div>@endforelse</div>
@endsection
