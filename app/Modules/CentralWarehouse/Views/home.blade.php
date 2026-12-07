@extends('layouts.app')
@section('title', 'Gudang Pusat')
@section('content')
<x-page-header title="Gudang Pusat" subtitle="Terima barang lewat PO, kirim ke outlet, dan pantau stok pusat. Pilih menu." />
@if($frozen)<div class="alert alert-error mb-4 font-semibold">Gudang sedang opname — transaksi stok ditunda sampai opname selesai.</div>@endif
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
<div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
    @foreach($cards as [$label, $hint, $url, $danger])
        <a href="{{ $url }}" class="group flex items-center gap-3 rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md hover:ring-2 hover:ring-primary/40 {{ $danger ? 'ring-2 ring-error/50' : '' }}">
            <div class="grid size-10 shrink-0 place-items-center rounded-lg {{ $danger ? 'bg-error/10 text-error' : 'bg-primary/10 text-primary' }}"><x-menu-icon name="warehouse" /></div>
            <div class="min-w-0 flex-1"><div class="font-medium">{{ $label }} @if($danger)<span class="badge badge-error badge-sm">{{ $danger }}</span>@endif</div><div class="truncate text-xs text-base-content/65">{{ $hint }}</div></div>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4 text-base-content/40 group-hover:text-primary"><path d="m9 6 6 6-6 6"/></svg></a>
    @endforeach
</div>
@endsection
