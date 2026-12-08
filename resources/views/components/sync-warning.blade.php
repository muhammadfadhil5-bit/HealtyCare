{{-- Spec Sinkronisasi §11/§14: peringatan merah sinkron (IT, Admin Outlet, Finance untuk 6 jam). --}}
@php
    $syncWarnings = [];
    if (auth()->check()) {
        if (config('erp.mode') === 'cloud') {
            $syncWarnings = \App\Core\Sync\SyncMonitor::warningsFor(auth()->user());
        } elseif (auth()->user()->can('sync.monitor') && \Illuminate\Support\Facades\Schema::hasColumn('sync_outbox', 'seq')) {
            $st = \App\Core\Sync\Outbox::stats();
            if ($st['oldest_pending_at'] && \Illuminate\Support\Carbon::parse($st['oldest_pending_at'])->lt(now()->subHours((int) config('sync.warn_hours', 6)))) $syncWarnings[] = 'Ada data menunggu terkirim lebih dari '.config('sync.warn_hours', 6).' jam.';
            if ($st['stuck']) $syncWarnings[] = $st['stuck'].' data gagal dikirim. Lihat Monitoring Sinkronisasi.';
        }
    }
@endphp
@if($syncWarnings)
<div class="alert alert-error mb-4 text-sm" data-sync-warning><div>
    <div class="font-semibold">Peringatan sinkronisasi</div>
    @foreach($syncWarnings as $w)<div>{{ $w }}</div>@endforeach
    @if(\Illuminate\Support\Facades\Route::has('sync.monitor') && auth()->user()->can('sync.monitor'))<a href="{{ route('sync.monitor') }}" class="link text-xs">Buka Monitoring Sinkronisasi</a>@endif
</div></div>
@endif
