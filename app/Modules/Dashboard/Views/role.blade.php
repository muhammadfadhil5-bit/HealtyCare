@extends('layouts.app')
@section('title', $title)
@section('content')
<x-sync-warning />
<x-handoff-alert />
<x-page-header :title="$title" subtitle="Hal yang perlu ditindaklanjuti hari ini, untuk semua outlet." />
<div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3" data-role-dashboard>
    @forelse($cards as $card)
        @php [$label, $value, $hint, $url] = $card; $danger = $card[4] ?? false; @endphp
        <a href="{{ $url ?? '#' }}" class="card bg-base-100 shadow-sm transition hover:shadow-md {{ $danger ? 'ring-2 ring-error text-error' : '' }}"><div class="card-body gap-1 p-4">
            <div class="text-sm text-base-content/70">{{ $label }}</div><div class="text-3xl font-semibold">{{ $value }}</div><div class="text-xs text-base-content/60">{{ $hint }}</div></div></a>
    @empty<div class="text-base-content/60">Belum ada data.</div>@endforelse
</div>
@endsection
