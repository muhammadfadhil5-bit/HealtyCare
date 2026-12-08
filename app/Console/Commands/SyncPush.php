<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use App\Models\SyncOutbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class SyncPush extends Command
{
    protected $signature = 'erp:sync-push {--batch=100}';
    protected $description = 'Kirim sync_outbox lokal ke cloud (jadwalkan tiap menit). Aman dijalankan saat offline.';

    public function handle(): int
    {
        $outlet = Outlet::current();
        $cloud = rtrim((string) config('erp.cloud_url'), '/');
        if (config('erp.mode') !== 'local' || ! $outlet || ! $cloud) {
            $this->warn('Bukan server lokal teraktivasi / ERP_CLOUD_URL kosong.');
            return self::SUCCESS;
        }

        $rows = SyncOutbox::where('status', 'pending')->orderBy('id')->limit((int) $this->option('batch'))->get();
        if ($rows->isEmpty()) {
            return self::SUCCESS;
        }

        Cache::put('erp.syncing.'.$outlet->id, true, now()->addMinute());
        try {
            $res = Http::withHeaders(['X-Outlet-Key' => $outlet->sync_key, 'X-App-Version' => config('erp.version')])->acceptJson()->timeout(30)
                ->post("$cloud/api/sync/push", ['records' => $rows->map(fn ($r) => [
                    'entity' => $r->entity, 'entity_id' => $r->entity_id, 'version' => $r->version, 'payload' => json_decode($r->payload, true),
                ])->all(), 'outbox_pending' => max(0, SyncOutbox::where('status', 'pending')->count() - $rows->count())]); // Spec Integrasi §8: sisa antrean
        } catch (\Throwable $e) {
            Cache::forget('erp.syncing.'.$outlet->id);
            Cache::put('erp.cloud-online.'.$outlet->id, false, now()->addSeconds(20));
            $this->warn('Cloud tidak terjangkau (offline?). Data tetap di antrian.');
            return self::SUCCESS;
        }

        Cache::forget('erp.syncing.'.$outlet->id);
        if ($res->successful()) {
            Cache::put('erp.cloud-online.'.$outlet->id, true, now()->addSeconds(20));
            SyncOutbox::whereIn('id', $rows->pluck('id'))->update(['status' => 'sent']);
            $this->info($rows->count().' record terkirim.');
        } else {
            Cache::put('erp.cloud-online.'.$outlet->id, false, now()->addSeconds(20));
            SyncOutbox::whereIn('id', $rows->pluck('id'))->increment('attempts', 1, ['last_error' => 'HTTP '.$res->status()]);
            $this->error('Gagal: HTTP '.$res->status());
        }
        return self::SUCCESS;
    }
}
