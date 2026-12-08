@extends('layouts.app')
@section('title', $outlet->name)
@section('content')
<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-semibold">{{ $outlet->name }} <span class="text-sm text-base-content/65">{{ $outlet->code }}</span></h1>
    <div class="flex gap-2">
        @if($outlet->status === 'inactive')
            <form method="POST" action="{{ route('outlets.reactivate', $outlet) }}">@csrf<button class="border rounded-lg px-3 py-1.5 text-sm btn">Aktifkan kembali</button></form>
        @else
            <form method="POST" action="{{ route('outlets.deactivate', $outlet) }}" onsubmit="return confirm('Nonaktifkan outlet? Data tidak dihapus.')">@csrf<button class="border border-error/50 text-error rounded-lg px-3 py-1.5 text-sm btn">Nonaktifkan</button></form>
        @endif
    </div>
</div>

@if(session('token'))
    <div class="bg-warning/10 border border-warning/50 rounded-xl p-4 mb-4">
        <div class="font-semibold mb-1">Token aktivasi (hanya tampil sekali)</div>
        <code class="block bg-base-100 rounded px-3 py-2 break-all">{{ session('token') }}</code>
        <p class="text-sm mt-2">Di server outlet jalankan:</p>
        <code class="block bg-base-100 rounded px-3 py-2 text-sm break-all">php artisan erp:install-outlet {{ session('token') }} --cloud={{ url('/') }}</code>
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-1">
        <div><b>Klasifikasi:</b> {{ $outlet->classification_label }}</div>
        <div><b>Status:</b> {{ $outlet->status }}</div>
        <div><b>Kota:</b> {{ $outlet->city ?? '-' }} · <b>Telp:</b> {{ $outlet->phone ?? '-' }}</div>
        <div><b>Alamat:</b> {{ $outlet->address ?? '-' }}</div>
        <div><b>Penjamin:</b> {{ collect($outlet->payers)->map(fn($p) => config("erp.payers.$p"))->join(', ') }}</div>
        <div><b>Aktivasi:</b> {{ $outlet->activated_at?->format('d M Y H:i') ?? 'belum' }}</div>
        <div><b>Terakhir terhubung:</b> {{ $outlet->last_seen_at?->diffForHumans() ?? '-' }}</div>
    </div>
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm">
        <div class="font-semibold mb-2">Layanan & modul di server outlet</div>
        <ul class="list-disc pl-5 space-y-0.5">@foreach($outlet->services as $s)<li>{{ config("erp.services.$s.label") }}</li>@endforeach</ul>
        <div class="mt-2 text-base-content/65">Modul: {{ implode(', ', \App\Core\Outlet\ServiceCatalog::modulesFor($outlet->services)) }}</div>
    </div>
</div>
@if($outlet->status === 'pending')
    <form method="POST" action="{{ route('outlets.token', $outlet) }}" class="mt-4">@csrf<button class="border rounded-lg px-3 py-1.5 text-sm btn">Buat ulang token aktivasi</button></form>
@endif
@if($outlet->activated_at)
    <form method="POST" action="{{ route('outlets.revoke-sync', $outlet) }}" class="mt-4" onsubmit="return confirm('Cabut token server outlet ini? Server lama langsung terputus dari pusat.')">@csrf
        <button class="btn btn-sm btn-error btn-outline">Cabut token server & terbitkan token baru</button>
        <span class="text-xs text-base-content/60 ml-2">{{ $outlet->sync_key_hash ? 'Token server aktif.' : 'Token server dicabut — menunggu server baru diaktivasi.' }}</span></form>
@endif
@endsection
