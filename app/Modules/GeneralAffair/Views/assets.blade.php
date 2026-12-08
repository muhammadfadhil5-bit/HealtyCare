@extends('layouts.app')
@section('title', 'Inventaris & Aset Tetap')
@section('content')
<x-page-header title="Inventaris & aset tetap" subtitle="Saat barang non-medis diterima, centang sebagai aset tetap dengan lokasi dan penanggung jawab. Finance mengonfirmasi nilainya." />
<div class="mb-4"><a href="{{ route('entity.index', 'ga_assets') }}" class="btn btn-ghost btn-sm -ml-2">Kelola inventaris umum</a></div>
@if(session('status'))<div class="alert alert-success mb-4 text-sm">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4 text-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@php $st = ['proposed' => ['Menunggu Finance', 'badge-warning'], 'confirmed' => ['Aset tetap', 'badge-success'], 'rejected' => ['Bukan aset', 'badge-ghost']]; @endphp
<div class="card bg-base-100 shadow-sm"><div class="card-body p-4 text-sm">
@forelse($rows as $a)@php $s = $st[$a->asset_status] ?? null; @endphp
<div class="flex flex-wrap items-center gap-2 border-t border-base-200 py-2"><span class="flex-1">{{ $a->code }} · {{ $a->name }} · {{ $a->location }}@if($s) <span class="badge badge-sm {{ $s[1] }}">{{ $s[0] }}</span>@endif @if($a->asset_reject_reason)· {{ $a->asset_reject_reason }}@endif</span>
@can('assets.propose')@if(! in_array($a->asset_status, ['proposed', 'confirmed'], true))
<form method="POST" action="{{ route('ga.assets.propose', $a->id) }}" class="flex flex-wrap gap-1">@csrf<input name="location" value="{{ $a->location }}" required placeholder="Lokasi" class="input input-bordered input-xs"><input name="pic" required placeholder="Penanggung jawab" class="input input-bordered input-xs">
<select name="po_id" class="select select-bordered select-xs" aria-label="PO asal"><option value="">PO asal (opsional)</option>@foreach($pos as $id => $no)<option value="{{ $id }}">{{ $no }}</option>@endforeach</select><button class="btn btn-outline btn-xs">Aset tetap</button></form>@endif @endcan</div>
@empty<div class="text-base-content/60">Belum ada inventaris.</div>@endforelse</div></div>
@endsection
