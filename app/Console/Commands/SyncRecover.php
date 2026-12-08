<?php

namespace App\Console\Commands;

use App\Models\Outlet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Sinkronisasi §15 (C11, PT-8): pemulihan server lokal dari backup.
 * 1) antrean di backup dikirim (cloud mengabaikan yang sudah ada), 2) data transaksi outlet ditarik kembali dari cloud,
 * 3) perubahan master ditarik mulai cursor di backup. Nomor dokumen otomatis melanjutkan dari nomor tertinggi (DocNumber).
 */
class SyncRecover extends Command
{
    protected $signature = 'erp:sync-recover';

    protected $description = 'Pulihkan server lokal: kirim antrean, tarik kembali data transaksi outlet & master dari cloud';

    public function handle(): int
    {
        $outlet = Outlet::current();
        $cloud = rtrim((string) config('erp.cloud_url'), '/');
        if (config('erp.mode') !== 'local' || ! $outlet || ! $cloud) {
            $this->warn('Bukan server lokal teraktivasi / ERP_CLOUD_URL kosong.');

            return self::SUCCESS;
        }
        for ($i = 0; $i < 1000 && DB::table('sync_outbox')->where('status', 'pending')->exists(); $i++) {
            $before = DB::table('sync_outbox')->where('status', 'pending')->count();
            Artisan::call('erp:sync-push', ['--force' => true]);
            if (DB::table('sync_outbox')->where('status', 'pending')->count() >= $before) {
                break;
            }
        }
        $n = 0;
        foreach (config('erp.sync_up', []) as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'outlet_id')) {
                continue;
            }
            $cols = array_flip(Schema::getColumnListing($table));
            $after = '';
            do {
                $res = Http::withHeaders(['X-Outlet-Key' => $outlet->sync_key, 'X-App-Version' => config('erp.version')])->acceptJson()->timeout(60)
                    ->get("$cloud/api/sync/recover", ['table' => $table, 'after' => $after]);
                if (! $res->successful()) {
                    break;
                }
                foreach ($res->json('rows', []) as $row) {
                    $n += DB::table($table)->insertOrIgnore(array_intersect_key($row, $cols));   // tanpa outbox: sudah ada di cloud
                    $after = $row['id'];
                }
            } while ($res->json('more'));
        }
        Artisan::call('erp:sync-pull');
        $this->info("$n data transaksi outlet dipulihkan dari cloud.");

        return self::SUCCESS;
    }
}
