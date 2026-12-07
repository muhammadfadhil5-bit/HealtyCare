@extends('layouts.app')
@section('title', 'SATUSEHAT')
@section('content')
@php $stLabel = ['PENDING' => 'Menunggu', 'PROCESSING' => 'Diproses', 'SENT' => 'Terkirim', 'FAILED' => 'Gagal', 'NEEDS_ATTENTION' => 'Perlu dicek'];
     $stClass = ['PENDING' => 'badge-ghost', 'PROCESSING' => 'badge-info', 'SENT' => 'badge-success', 'FAILED' => 'badge-error', 'NEEDS_ATTENTION' => 'badge-warning']; @endphp
<x-page-header title="Pengiriman SATUSEHAT" subtitle="{{ request('status') ? 'Status: '.($stLabel[request('status')] ?? request('status')) : 'Semua data kunjungan yang dikirim outlet ke SATUSEHAT.' }}"><a class="btn btn-ghost btn-sm" href="{{ route('satusehat.home') }}">← Kembali</a>@can('outlets.manage')<a class="btn btn-outline btn-sm" href="{{ route('satusehat.credentials') }}">Kelola kredensial</a>@endcan</x-page-header>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table">
    <thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Waktu</th><th>Outlet</th><th>Sumber</th><th>Status</th><th>Percobaan</th><th>Catatan</th><th></th></tr></thead>
    @forelse($submissions as $s)
        <tr class="border-t align-top">
            <td class="p-3">{{ $s->created_at->format('d M H:i') }}</td><td>{{ $s->outlet->name }}</td>
            <td>{{ $s->source_type }}<div class="text-xs text-base-content/65">{{ \Illuminate\Support\Str::limit($s->source_id, 12) }}</div></td>
            <td><span class="badge badge-sm badge-soft {{ $stClass[$s->status] ?? 'badge-ghost' }}">{{ $stLabel[$s->status] ?? $s->status }}</span></td><td>{{ $s->attempts }}</td><td class="max-w-xs">{{ $s->last_error }}</td>
            <td>@if($s->status !== 'SENT')@can('satusehat.retry')<form method="POST" action="{{ route('satusehat.retry', $s) }}">@csrf<button class="btn btn-outline btn-xs">Ulangi</button></form>@endcan @endif</td>
        </tr>
    @empty
        <tr><td class="p-4 text-base-content/65" colspan="7">Belum ada pengiriman.</td></tr>
    @endforelse
</table></div>
@endsection
