@extends('layouts.app')
@section('title', 'Dashboard Manajemen')
@section('content')
<x-sync-warning />
<x-handoff-alert />
<h1 class="text-2xl font-semibold mb-4">Dashboard Manajemen</h1>
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    @foreach([['Outlet aktif', $outletsActive], ['Menunggu aktivasi', $outletsPending], ['Booking hari ini', $bookingsToday], ['SATUSEHAT gagal/perlu cek', ($submissions['FAILED'] ?? 0) + ($submissions['NEEDS_ATTENTION'] ?? 0)]] as [$label, $val])
        <div class="bg-base-100 rounded-xl shadow p-4"><div class="text-sm text-base-content/65">{{ $label }}</div><div class="text-3xl font-semibold">{{ $val }}</div></div>
    @endforeach
</div>
<div class="bg-base-100 rounded-xl shadow p-4">
    <h2 class="font-semibold mb-2">Outlet terbaru</h2>
    <div class="overflow-x-auto"><table class="table table-sm">
        <thead><tr><th>Outlet</th><th>Klasifikasi</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($recent as $o)
            <tr><td class="font-medium">{{ $o->name }}</td><td>{{ $o->classification_label }}</td>
                <td>@php $st = ['active' => ['Aktif', 'badge-success'], 'pending' => ['Menunggu aktivasi', 'badge-warning'], 'inactive' => ['Nonaktif', 'badge-ghost'], 'suspended' => ['Ditangguhkan', 'badge-error']][$o->status] ?? [ucfirst((string) $o->status), 'badge-ghost']; @endphp<span class="badge badge-sm badge-soft {{ $st[1] }}">{{ $st[0] }}</span></td></tr>
        @empty
            <tr><td colspan="3" class="text-base-content/65">Belum ada outlet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>
@endsection
