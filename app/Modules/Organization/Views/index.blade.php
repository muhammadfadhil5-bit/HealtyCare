@extends('layouts.app')
@section('title', 'Outlet')
@section('content')
<x-page-header title="Outlet" :subtitle="$outlets->count().' outlet terdaftar · '.$outlets->where('status', 'active')->count().' aktif · '.$outlets->where('status', 'pending')->count().' menunggu aktivasi'"><a href="{{ route('sync.monitor') }}" class="btn btn-outline btn-sm">Monitoring sinkronisasi</a><a href="{{ route('billing.tariffs') }}" class="btn btn-outline btn-sm">Tarif layanan</a><a href="{{ route('outlets.create') }}" class="btn btn-primary btn-sm">Buat outlet</a></x-page-header>
<div class="table-wrap rounded-xl bg-base-100 shadow">
    <table class="table table-zebra text-sm">
        <thead><tr><th class="p-3">Kode</th><th>Nama</th><th>Klasifikasi</th><th>Layanan</th><th>Status</th><th>Terakhir terhubung</th></tr></thead>
        @forelse($outlets as $o)
            <tr class="border-t">
                <td class="font-mono text-xs">{{ $o->code }}</td>
                <td><a class="link link-primary font-medium" href="{{ route('outlets.show', $o) }}">{{ $o->name }}</a></td>
                <td>{{ $o->classification_label }}</td>
                <td>{{ count($o->services) }} layanan</td>
                <td>@php $st = ['active' => ['Aktif', 'badge-success'], 'pending' => ['Menunggu aktivasi', 'badge-warning'], 'inactive' => ['Nonaktif', 'badge-ghost'], 'suspended' => ['Ditangguhkan', 'badge-error']][$o->status] ?? [ucfirst((string) $o->status), 'badge-ghost']; @endphp<span class="badge badge-sm badge-soft {{ $st[1] }}">{{ $st[0] }}</span></td>
                <td>{{ $o->last_seen_at?->diffForHumans() ?? '-' }}</td>
            </tr>
        @empty
            <tr><td class="p-4 text-base-content/65" colspan="6">Belum ada outlet.</td></tr>
        @endforelse
    </table>
</div>
@endsection
