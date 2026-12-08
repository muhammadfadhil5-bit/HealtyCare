@extends('layouts.app')
@section('title', 'Monitoring Sinkronisasi')
@section('content')
@php $modeLabel = ['realtime' => ['Online (realtime)', 'badge-success'], 'periodic' => ['Online (berkala)', 'badge-info'], 'offline' => ['Offline', 'badge-error']]; $t = fn ($d) => $d ? $d->diffForHumans() : '—'; @endphp
<x-page-header title="Monitoring Sinkronisasi" subtitle="Status sinkron server outlet ke pusat: jalur realtime (WebSocket) atau berkala (HTTP tiap 1 menit), antrean, dan data yang tertunda atau gagal." />
<a href="{{ route('dashboard') }}" class="btn btn-sm mb-3">← Kembali ke Dashboard</a>
@if($local)
    <div class="grid gap-3 sm:grid-cols-4 mb-4" data-local-sync>
        <div class="card bg-base-100 shadow-sm p-4"><div class="text-xs text-base-content/60">Status</div><div class="font-semibold">{{ $status['label'] ?? '—' }}</div></div>
        <div class="card bg-base-100 shadow-sm p-4"><div class="text-xs text-base-content/60">Menunggu dikirim</div><div class="font-semibold">{{ $local['pending'] }}</div><div class="text-xs">Tertunda {{ $local['deferred'] }} · gagal {{ $local['failed'] }}</div></div>
        <div class="card bg-base-100 shadow-sm p-4 {{ $local['stuck'] ? 'border border-error' : '' }}"><div class="text-xs text-base-content/60">Macet (gagal 5×)</div><div class="font-semibold {{ $local['stuck'] ? 'text-error' : '' }}">{{ $local['stuck'] }}</div></div>
        <div class="card bg-base-100 shadow-sm p-4"><div class="text-xs text-base-content/60">Terlama menunggu</div><div class="font-semibold">{{ $local['oldest_pending_at'] ? \Illuminate\Support\Carbon::parse($local['oldest_pending_at'])->diffForHumans() : '—' }}</div><div class="text-xs">Backup: {{ $local['last_backup_at'] ? \Illuminate\Support\Carbon::parse($local['last_backup_at'])->diffForHumans() : '—' }}</div></div>
    </div>
@else
    @foreach($rows as $r)
    <div class="card bg-base-100 shadow-sm mb-3 {{ $r->warnings ? 'border border-error' : '' }}" data-outlet-sync="{{ $r->code }}"><div class="card-body p-4">
        <div class="flex flex-wrap items-center gap-2"><div class="font-semibold">{{ $r->name }}</div><span class="badge badge-sm {{ $modeLabel[$r->mode][1] }}">{{ $modeLabel[$r->mode][0] }}</span>
            @if($r->token_revoked)<span class="badge badge-sm badge-warning">Token dicabut</span>@endif
            <span class="text-xs text-base-content/60 ml-auto">Terakhir terlihat {{ $t($r->last_seen) }} · sinkron {{ $t($r->last_sync) }}</span></div>
        @foreach($r->warnings as $w)<div class="text-sm text-error font-medium">{{ $w }}</div>@endforeach
        <div class="grid gap-2 sm:grid-cols-6 text-sm mt-1">
            <div>Pending <b>{{ $r->pending }}</b></div><div>Tertunda <b>{{ $r->deferred }}</b></div><div>Gagal <b>{{ $r->failed }}</b></div><div>Macet <b class="{{ $r->stuck ? 'text-error' : '' }}">{{ $r->stuck }}</b></div>
            <div>Terlama {{ $t($r->oldest_pending) }}</div><div>Versi {{ $r->app_version ?? '—' }} · backup {{ $t($r->last_backup) }}</div>
        </div>
        @if($r->entities->isNotEmpty())<div class="text-xs text-base-content/60 mt-1">Terakhir sinkron per jenis data: {{ $r->entities->map(fn ($e) => $e->entity.' '.\Illuminate\Support\Carbon::parse($e->last_at)->diffForHumans())->implode(' · ') }}</div>@endif
    </div></div>
    @endforeach
@endif
@if($problems->isNotEmpty())
<h2 class="font-semibold mt-4 mb-2">Data tertunda / gagal</h2>
<div class="card bg-base-100 shadow-sm overflow-x-auto"><table class="table table-sm"><thead><tr><th>Jenis</th><th>ID</th><th>Status</th><th>Keterangan</th><th>Sejak</th></tr></thead><tbody>
@foreach($problems as $p)<tr><td>{{ $p->entity }}</td><td class="font-mono text-xs">{{ \Illuminate\Support\Str::limit($p->entity_id, 13) }}</td><td>{{ $p->status }}</td><td class="text-xs">{{ $p->error ?? $p->last_error ?? '' }}</td><td class="text-xs">{{ \Illuminate\Support\Carbon::parse($p->created_at)->diffForHumans() }}</td></tr>@endforeach
</tbody></table></div>
@endif
@if($conflicts->isNotEmpty())
<h2 class="font-semibold mt-4 mb-2">Konflik sinkron (IT)</h2>
<div class="card bg-base-100 shadow-sm overflow-x-auto" data-sync-conflicts><table class="table table-sm"><thead><tr><th>Waktu</th><th>Outlet</th><th>Data</th><th>Pemenang</th><th>Versi kalah</th></tr></thead><tbody>
@foreach($conflicts as $c)<tr><td class="text-xs">{{ $c->created_at }}</td><td>{{ $names[$c->outlet_id] ?? '—' }}</td><td>{{ $c->entity }} <span class="font-mono text-xs">{{ \Illuminate\Support\Str::limit($c->entity_id, 13) }}</span></td><td>{{ $c->winner === 'local' ? 'Outlet' : 'Pusat' }}</td><td>v{{ $c->losing_version }}</td></tr>@endforeach
</tbody></table></div>
@endif
@endsection
