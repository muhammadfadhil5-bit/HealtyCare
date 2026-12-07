@extends('layouts.app')
@section('title', 'Distribusi')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Distribusi" subtitle="Disiapkan → Dalam perjalanan (kurir + resi) → Diterima / selisih." />
@php $st = config('entities.distributions.fields.status.o', []); @endphp
@can('warehouse.manage')
<form method="POST" action="{{ route('warehouse.distribute') }}" class="bg-base-100 rounded-xl shadow p-4 mb-6 grid grid-cols-1 md:grid-cols-5 gap-2 text-sm">@csrf<div class="md:col-span-5 font-semibold text-base">Kirim ke outlet tanpa permintaan</div>
    <select name="outlet_id" class="select select-bordered select-sm w-full">@foreach($outlets as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
    <select name="item_id" class="select select-bordered select-sm w-full">@foreach($itemNames as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
    <input type="number" step="0.01" name="qty" placeholder="Jumlah" class="input input-bordered input-sm w-full" required><input name="notes" placeholder="Catatan" class="input input-bordered input-sm w-full"><button class="btn btn-primary btn-sm">Siapkan (FEFO)</button></form>
@endcan
<div class="space-y-3">@forelse($rows as $no => $g)@php $f = $g->first(); $late = \App\Core\Inventory\WarehouseService::isLate($f); @endphp
<div class="bg-base-100 rounded-xl shadow p-4 text-sm {{ $late ? 'ring-2 ring-error' : '' }}"><div class="flex flex-wrap items-center gap-2 font-semibold">{{ $no }} · {{ $outletNames[$f->outlet_id] ?? '' }} <span class="badge badge-sm {{ $late ? 'badge-error' : '' }}">{{ $st[$f->status] ?? $f->status }}{{ $late ? ' > 3 hari' : '' }}</span>
    @if($f->courier)<span class="font-normal">{{ $f->courier }} · resi {{ $f->tracking_no }} · {{ $f->shipped_at }}</span>@endif<a href="{{ route('warehouse.print', $no) }}" class="ml-auto text-primary font-normal">Cetak</a></div>
    @foreach($g as $d)<div class="border-t py-1 flex flex-wrap items-center gap-2"><span class="flex-1">{{ $itemNames[$d->item_id] ?? '' }} · batch {{ $d->batch_no }} · {{ $d->qty }}@if($d->status === 'received_diff' || $d->resolution) · diterima {{ (float) $d->received_qty }}, rusak {{ (float) $d->damaged_qty }} · {{ $d->diff_note }} {{ $d->resolution ? '· '.$d->resolution : '' }}@endif</span>
        @can('warehouse.manage')@if($d->status === 'received_diff')<form method="POST" action="{{ route('warehouse.resolve', $d->id) }}" class="flex gap-1">@csrf<select name="action" class="select select-bordered select-xs"><option value="resend">Kirim ulang</option><option value="lost">Hilang dalam pengiriman</option><option value="miscount">Salah hitung pusat</option></select><button class="btn btn-outline btn-xs">Selesaikan</button></form>@endif @endcan</div>@endforeach
    @can('warehouse.manage')@if($f->status === 'prepared')<div class="flex flex-wrap gap-2 mt-2"><form method="POST" action="{{ route('warehouse.ship', $no) }}" class="flex gap-1">@csrf<input name="courier" required placeholder="Kurir / sopir" class="input input-bordered input-xs"><input name="tracking_no" required placeholder="No. resi" class="input input-bordered input-xs"><button class="btn btn-primary btn-xs">Kirim</button></form>
        <form method="POST" action="{{ route('warehouse.cancel', $no) }}">@csrf<button class="btn btn-ghost btn-xs">Batal</button></form></div>@endif @endcan</div>
@empty<div class="text-base-content/65 text-sm">Belum ada distribusi.</div>@endforelse</div>
@endsection
