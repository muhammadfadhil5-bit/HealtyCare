@extends('layouts.app')
@section('title', 'Pembelian & Pemasok')
@section('content')
<x-page-header title="Pembelian & Pemasok" subtitle="Semua pembelian dibuat terpusat oleh Purchasing. Pilih menu." />
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
<div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
    @foreach($cards as [$label, $hint, $url])
        <a href="{{ $url }}" class="group flex items-center gap-3 rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md hover:ring-2 hover:ring-primary/40">
            <div class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><x-menu-icon name="truck" /></div>
            <div class="min-w-0 flex-1"><div class="font-medium">{{ $label }}</div><div class="truncate text-xs text-base-content/65">{{ $hint }}</div></div>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4 text-base-content/40 group-hover:text-primary"><path d="m9 6 6 6-6 6"/></svg></a>
    @endforeach
</div>
@endsection
