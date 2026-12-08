@extends('layouts.app')
@section('title', 'Aset dari GA')
@section('content')
<x-page-header title="Konfirmasi aset tetap dari GA" subtitle="Konfirmasi harga perolehan dan umur ekonomis; aset disusutkan mulai bulan berikutnya." />
@include('finance::_tabs')
@if(session('status'))<div class="alert alert-success mb-4 text-sm">{{ session('status') }}</div>@endif
@php $st = ['proposed' => ['Menunggu Finance', 'badge-warning'], 'confirmed' => ['Aset tetap', 'badge-success'], 'rejected' => ['Bukan aset', 'badge-ghost']]; @endphp
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4 text-sm">
@forelse($rows as $a)@php $s = $st[$a->asset_status] ?? [$a->asset_status, '']; @endphp
<div class="flex flex-wrap items-center gap-2 border-t border-base-200 py-2"><span class="flex-1">{{ $a->code }} · {{ $a->name }} · {{ $a->location }} · PJ {{ $a->pic }}@if($a->po_id) · PO {{ $po[$a->po_id] ?? '' }}@endif <span class="badge badge-sm {{ $s[1] }}">{{ $s[0] }}</span>@if($a->asset_reject_reason) · {{ $a->asset_reject_reason }}@endif</span>
@if($a->asset_status === 'proposed')
<form method="POST" action="{{ route('finance.assets.decide', $a->id) }}" class="flex gap-1">@csrf<input type="number" step="0.01" name="cost" value="{{ $a->cost }}" placeholder="Harga perolehan" class="input input-bordered input-xs w-32" aria-label="Harga perolehan"><input type="number" name="life_months" placeholder="Umur (bln)" class="input input-bordered input-xs w-24" aria-label="Umur ekonomis"><button name="decision" value="confirm" class="btn btn-primary btn-xs">Konfirmasi</button></form>
<form method="POST" action="{{ route('finance.assets.decide', $a->id) }}" class="flex gap-1">@csrf<input name="reason" placeholder="Alasan bukan aset" class="input input-bordered input-xs"><button name="decision" value="reject" class="btn btn-outline btn-xs">Tolak</button></form>@endif</div>
@empty<div class="text-base-content/60">Belum ada usulan dari GA.</div>@endforelse</div></div>
@endsection
