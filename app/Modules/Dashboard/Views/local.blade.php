@extends('layouts.app')
@section('title', 'Dashboard Outlet')
@section('content')
<h1 class="text-2xl font-semibold mb-4">{{ $outlet->name ?? 'Outlet belum diaktivasi' }}</h1>
<x-sync-warning />
@can('sync.monitor')<a href="{{ route('sync.monitor') }}" class="btn btn-sm mb-3">Monitoring sinkronisasi</a>@endcan
@if(! $outlet)
    <div class="bg-warning/10 border border-warning/40 rounded-xl p-4 text-sm">
        Server ini belum terhubung ke cloud. Jalankan: <code class="bg-base-100 px-1 rounded">php artisan erp:install-outlet TOKEN --cloud=https://erp.contoh.id</code>
    </div>
@else
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="bg-base-100 rounded-xl shadow p-4"><div class="text-sm text-base-content/65">Klasifikasi</div><div class="text-lg font-semibold">{{ $outlet->classification_label }}</div></div>
        @if($lastSent === null ? $outboxPending > 0 : $lastSent->lt(now()->subHours(24)))<div class="alert alert-warning lg:col-span-3 text-sm" data-sync-stale>Outlet ini belum sinkron ke cloud lebih dari 24 jam. Finance tidak bisa menutup buku sampai data terkirim.</div>@endif
        <div class="bg-base-100 rounded-xl shadow p-4"><div class="text-sm text-base-content/65">Antrian sinkronisasi</div><div class="text-lg font-semibold">{{ $outboxPending }} menunggu kirim</div></div>
        <div class="bg-base-100 rounded-xl shadow p-4"><div class="text-sm text-base-content/65">Layanan aktif</div><div class="text-sm">{{ collect($outlet->services)->map(fn($s) => config("erp.services.$s.label"))->join(', ') }}</div></div>
    </div>
    @if($visitsToday !== null)<div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4"><div class="bg-base-100 rounded-xl shadow p-4"><div class="text-sm text-base-content/65">Kunjungan hari ini</div><div class="text-3xl font-semibold">{{ $visitsToday }}</div></div><div class="bg-base-100 rounded-xl shadow p-4"><div class="text-sm text-base-content/65">Tagihan belum lunas</div><div class="text-3xl font-semibold">{{ $unpaid ?? 0 }}</div></div></div>@endif
    <div class="bg-base-100 rounded-xl shadow p-4 mt-4"><h2 class="font-semibold mb-2">Modul aktif</h2><div class="flex flex-wrap gap-2">@foreach(collect($modules)->filter(fn ($m) => ! ($p = config('erp.module_catalog.'.$m.'.permission')) || auth()->user()?->can($p)) as $m)<span class="px-2 py-1 rounded bg-base-200 text-sm">{{ config('erp.module_catalog.'.$m.'.label', ['Entities' => 'Data Master'][$m] ?? $m) }}</span>@endforeach</div></div>
@endif
@endsection
