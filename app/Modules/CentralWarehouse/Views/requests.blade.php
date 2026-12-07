@extends('layouts.app')
@section('title', 'Permintaan Outlet')
@section('content')
@include('centralwarehouse::_head')
<x-page-header title="Permintaan Outlet" subtitle="Setujui (kirim penuh atau sebagian) atau tolak dengan alasan." />
@php $st = config('entities.stock_requests.fields.status.o', []); @endphp
<div class="bg-base-100 rounded-xl shadow p-4 text-sm">
@forelse($requests as $q)<div class="border-t py-2 flex flex-wrap items-center gap-2"><span class="flex-1">{{ $outletNames[$q->outlet_id] ?? '' }} · {{ $itemNames[$q->item_id] ?? '' }} · diminta {{ $q->qty }} · terkirim {{ (float) $q->fulfilled_qty }} · <span class="badge badge-sm">{{ $st[$q->status] ?? $q->status }}</span>@if($q->reject_reason) · {{ $q->reject_reason }}@endif</span>
    @can('warehouse.manage')@if(in_array($q->status, ['requested', 'partial']))<form method="POST" action="{{ route('warehouse.requests.fulfill', $q->id) }}">@csrf<button class="btn btn-primary btn-xs">{{ $q->status === 'partial' ? 'Kirim sisa' : 'Setujui' }}</button></form>@endif
    @if($q->status === 'requested')<form method="POST" action="{{ route('warehouse.requests.reject', $q->id) }}" class="flex gap-1">@csrf<input name="reason" required placeholder="Alasan tolak" class="input input-bordered input-xs"><button class="btn btn-outline btn-xs">Tolak</button></form>@endif @endcan</div>
@empty<div class="text-base-content/65">Tidak ada permintaan.</div>@endforelse</div>
@endsection
