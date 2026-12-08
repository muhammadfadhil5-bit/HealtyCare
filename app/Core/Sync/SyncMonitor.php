<?php

namespace App\Core\Sync;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Spec Sinkronisasi §14 (C09): status sinkron per outlet untuk IT (semua outlet) dan Admin Outlet (outletnya). */
class SyncMonitor
{
    public static function rows(?string $outletId = null)
    {
        if (! Schema::hasTable('outlet_sync_state')) {
            return collect();
        }
        $states = DB::table('outlet_sync_state')->get()->keyBy('outlet_id');
        $entityTimes = DB::table('outlet_sync_status')->get()->groupBy('outlet_id');
        $deferredOld = DB::table('sync_inbox')->where('status', 'deferred')->where('created_at', '<', now()->subHours((int) config('sync.deferred_warn_hours', 24)))
            ->selectRaw('outlet_id, count(*) as n')->groupBy('outlet_id')->pluck('n', 'outlet_id');
        $inbox = DB::table('sync_inbox')->whereIn('status', ['deferred', 'failed'])->selectRaw('outlet_id, status, count(*) as n')->groupBy('outlet_id', 'status')->get()->groupBy('outlet_id');

        return DB::table('outlets')->whereIn('status', ['active', 'pending'])->whereNotNull('activated_at')->when($outletId, fn ($q) => $q->where('id', $outletId))->orderBy('name')->get()
            ->map(function ($o) use ($states, $entityTimes, $deferredOld, $inbox) {
                $s = $states[$o->id] ?? null;
                $seen = $o->last_seen_at ? Carbon::parse($o->last_seen_at) : null;
                $lastSync = ($o->last_push_at ?? null) ? Carbon::parse($o->last_push_at) : $seen;
                $wsSeen = $s?->ws_seen_at ? Carbon::parse($s->ws_seen_at) : null;
                $mode = $wsSeen && $wsSeen->gt(now()->subMinutes(2)) ? 'realtime' : ($seen && $seen->gt(now()->subMinutes(3)) ? 'periodic' : 'offline');
                $oldest = $s?->oldest_pending_at ? Carbon::parse($s->oldest_pending_at) : null;
                $hours = (int) config('sync.warn_hours', 6);
                $version = $s?->app_version ?? $o->app_version ?? null;
                $counts = collect($inbox[$o->id] ?? [])->pluck('n', 'status');
                $warnings = [];
                if (! $lastSync || $lastSync->lt(now()->subHours($hours)) || ($oldest && $oldest->lt(now()->subHours($hours)))) {
                    $warnings[] = "Lebih dari {$hours} jam tanpa sinkron.";
                }
                if ((int) ($s->stuck ?? 0) > 0) {
                    $warnings[] = ((int) $s->stuck).' data gagal dikirim. Lihat Monitoring Sinkronisasi.';
                }
                if ((int) ($deferredOld[$o->id] ?? 0) > 0) {
                    $warnings[] = ((int) $deferredOld[$o->id]).' data tertunda lebih dari 24 jam.';
                }
                if ($version && version_compare($version, (string) config('erp.version'), '<')) {
                    $warnings[] = "Versi aplikasi tertinggal ({$version}; terbaru ".config('erp.version').').';
                }

                return (object) ['id' => $o->id, 'name' => $o->name, 'code' => $o->code, 'mode' => $mode, 'last_seen' => $seen, 'last_sync' => $lastSync,
                    'entities' => collect($entityTimes[$o->id] ?? [])->sortBy('entity')->values(), 'pending' => (int) ($s->pending ?? $o->outbox_pending ?? 0),
                    'deferred' => (int) ($s->deferred ?? 0) + (int) ($counts['deferred'] ?? 0), 'failed' => (int) ($s->failed ?? 0) + (int) ($counts['failed'] ?? 0),
                    'stuck' => (int) ($s->stuck ?? 0), 'oldest_pending' => $oldest, 'app_version' => $version,
                    'last_backup' => $s?->last_backup_at ? Carbon::parse($s->last_backup_at) : null, 'warnings' => $warnings,
                    'token_revoked' => ! $o->sync_key_hash];
            });
    }

    /** Peringatan merah untuk dashboard: IT/Admin Outlet (outletnya) dan Finance (PT-9: peringatan 6 jam). */
    public static function warningsFor(User $user): array
    {
        if (config('erp.mode') !== 'cloud' || ! ($user->can('sync.monitor') || $user->role === 'finance')) {
            return [];
        }
        $scope = $user->role === 'outlet_admin' ? $user->outlet_id : null;
        $out = [];
        foreach (self::rows($scope) as $r) {
            $ws = $user->role === 'finance' ? array_filter($r->warnings, fn ($w) => str_contains($w, 'jam tanpa sinkron')) : $r->warnings;
            foreach ($ws as $w) {
                $out[] = $r->name.': '.$w;
            }
        }

        return $out;
    }
}
