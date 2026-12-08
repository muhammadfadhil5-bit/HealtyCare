<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use App\Models\SyncOutbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class SyncPush extends Command
{
    protected $signature = 'erp:sync-push {--batch=100} {--force : kirim walau WebSocket tersambung}';
    protected $description = 'Kirim sync_outbox lokal ke cloud (jadwalkan tiap menit). Aman dijalankan saat offline.';

    public function handle(): int
    {
        $outlet = Outlet::current();
        $cloud = rtrim((string) config('erp.cloud_url'), '/');
        if (config('erp.mode') !== 'local' || ! $outlet || ! $cloud) {
            $this->warn('Bukan server lokal teraktivasi / ERP_CLOUD_URL kosong.');
            return self::SUCCESS;
        }

        // §12: selama WebSocket tersambung, daemon yang mengirim; HTTP hanya cadangan.
        if (Cache::get('erp.ws-connected.'.$outlet->id) && ! $this->option('force')) {
            return self::SUCCESS;
        }
        $rows = \App\Core\Sync\Outbox::batch((int) $this->option('batch'));
        Cache::put('erp.syncing.'.$outlet->id, true, now()->addMinute());
        try {
            $res = Http::withHeaders(['X-Outlet-Key' => $outlet->sync_key, 'X-App-Version' => config('erp.version'), 'X-Sync-Transport' => 'periodic'])->acceptJson()->timeout(30)
                ->post("$cloud/api/sync/push", ['records' => $rows->map(fn ($r) => \App\Core\Sync\Outbox::message($r))->all(), 'stats' => \App\Core\Sync\Outbox::stats() + ['app_version' => config('erp.version')]]);
        } catch (\Throwable $e) {
            Cache::forget('erp.syncing.'.$outlet->id);
            Cache::put('erp.cloud-online.'.$outlet->id, false, now()->addSeconds(20));
            $this->warn('Cloud tidak terjangkau (offline?). Data tetap di antrian.');
            return self::SUCCESS;
        }

        Cache::forget('erp.syncing.'.$outlet->id);
        if ($res->successful()) {
            Cache::put('erp.cloud-online.'.$outlet->id, true, now()->addSeconds(90));
            $n = \App\Core\Sync\Outbox::applyAcks($res->json('acks', []), $res->json('missing_seq', []));
            $this->info("{$n['applied']} diterapkan, {$n['deferred']} tertunda, {$n['failed']} gagal, {$n['rejected']} ditolak.");
            if ($n['stuck']) {
                $this->error("{$n['stuck']} data gagal dikirim. Lihat Monitoring Sinkronisasi.");
            }
        } else {
            Cache::put('erp.cloud-online.'.$outlet->id, $res->status() !== 401 && $res->status() < 500, now()->addSeconds(20));
            $this->error($res->status() === 401 ? 'Server outlet tidak dikenali. Hubungi IT untuk token baru.' : 'Gagal: HTTP '.$res->status());
        }
        return self::SUCCESS;
    }
}
