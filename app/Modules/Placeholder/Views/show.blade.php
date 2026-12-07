@extends('layouts.app')
@section('title', $cfg['label'])
@section('content')
<x-page-header :title="$cfg['label']" subtitle="Pilih data yang ingin dikelola." />
@php $available = array_filter($entities, fn ($s) => in_array($s['mode'], ['both', config('erp.mode')], true)); @endphp
@if($available)
    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
        @foreach($available as $key => $e)
            @php $n = \Illuminate\Support\Facades\Schema::hasTable(\App\Core\Entities\EntityRegistry::table($e['table'] ?? $key)) ? \Illuminate\Support\Facades\DB::table(\App\Core\Entities\EntityRegistry::table($e['table'] ?? $key))->count() : null; @endphp
            <a href="{{ route('entity.index', $key) }}" class="group flex items-center gap-3 rounded-xl bg-base-100 p-4 shadow transition hover:shadow-md hover:ring-2 hover:ring-primary/40">
                <div class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><x-menu-icon :name="$cfg['icon'] ?? 'database'" /></div>
                <div class="min-w-0 flex-1"><div class="font-medium">{{ $e['label'] }}</div><div class="text-xs text-base-content/65">@if($n !== null){{ $n }} data · @endif{{ count($e['fields']) }} kolom</div></div>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4 text-base-content/40 group-hover:text-primary"><path d="m9 6 6 6-6 6"/></svg></a>
        @endforeach
    </div>
@else
    <div class="bg-base-100 rounded-xl shadow p-6 text-base-content/75">Modul <b>{{ $module }}</b> aktif tetapi belum punya halaman. Tambahkan di <code>app/Modules/{{ $module }}</code>.</div>
@endif
@endsection
