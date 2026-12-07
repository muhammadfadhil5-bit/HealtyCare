<?php

namespace App\Console\Commands;

use App\Core\Sync\DownTables;
use App\Models\Booking;
use App\Models\Outlet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;

class SyncPull extends Command
{
    protected $signature = 'erp:sync-pull {--full : tarik ulang semua}';
    protected $description = 'Tarik data master (tarif, obat, aturan cover, distribusi) dari cloud';

    public function handle(): int
    {
        $outlet = Outlet::current();
        $cloud = rtrim((string) config('erp.cloud_url'), '/');
        if (config('erp.mode') !== 'local' || ! $outlet || ! $cloud) {
            $this->warn('Bukan server lokal teraktivasi / ERP_CLOUD_URL kosong.');
            return self::SUCCESS;
        }

        $last = DB::table('counters')->where('key', 'pull:last')->value('value');
        $since = (! $this->option('full') && $last) ? now()->setTimestamp((int) $last)->subMinute()->toIso8601String() : null;

        Cache::put('erp.syncing.'.$outlet->id, true, now()->addMinute());
        try {
            $res = Http::withHeaders(['X-Outlet-Key' => $outlet->sync_key, 'X-App-Version' => config('erp.version')])->acceptJson()->timeout(60)->get("$cloud/api/sync/pull", array_filter(['since' => $since]));
        } catch (\Throwable) {
            Cache::forget('erp.syncing.'.$outlet->id);
            Cache::put('erp.cloud-online.'.$outlet->id, false, now()->addSeconds(20));
            $this->warn('Cloud tidak terjangkau. Dicoba lagi nanti.');
            return self::SUCCESS;
        }
        Cache::forget('erp.syncing.'.$outlet->id);
        if (! $res->successful()) {
            Cache::put('erp.cloud-online.'.$outlet->id, false, now()->addSeconds(20));
            $this->error('Gagal: HTTP '.$res->status());
            return self::FAILURE;
        }

        $n = 0;
        foreach ($res->json('tables', []) as $table => $rows) {
            if (! in_array($table, DownTables::all(), true) || ! Schema::hasTable($table)) {
                continue;
            }
            $cols = array_flip(Schema::getColumnListing($table));
            foreach ($rows as $row) {
                $data = array_intersect_key($row, $cols);
                if ($table === 'users') {
                    if (($row['account_type'] ?? null) !== 'OUTLET' || ($row['outlet_id'] ?? null) !== $outlet->id) continue;
                    $local = DB::table('users')->where('sync_uuid', $row['sync_uuid'] ?? '')->first()
                        ?? DB::table('users')->where('email', $row['email'] ?? '')->first();
                    if ($local && ($local->password_changed_at ?? null) && ($row['password_changed_at'] ?? null) && $local->password_changed_at > $row['password_changed_at']) {
                        unset($data['password'], $data['password_changed_at'], $data['must_change_password'], $data['failed_login_attempts'], $data['is_locked']);
                    }
                    if ($local) {
                        $data['id'] = $local->id;
                        DB::table('users')->updateOrInsert(['id' => $local->id], $data);
                    } else {
                        unset($data['id']);
                        DB::table('users')->insert($data);
                    }
                    $n++;
                    continue;
                }
                if ($table === 'password_reset_audits') {
                    $target = DB::table('users')->where('sync_uuid', $row['user_sync_uuid'] ?? '')->first();
                    $actor = DB::table('users')->where('sync_uuid', $row['actor_sync_uuid'] ?? '')->first();
                    if (! $target) continue;
                    $data['user_id'] = $target->id;
                    $data['actor_id'] = $actor?->id;
                    unset($data['id']);
                    DB::table($table)->updateOrInsert(['uuid' => $row['uuid']], $data);
                    $n++;
                    continue;
                }
                if ($table === 'bookings') {
                    $local = DB::table('bookings')->where('id', $row['id'])->first();
                    if ($local?->visit_id) {
                        // Booking yang sudah menjadi kunjungan tidak boleh berubah lagi dari cloud.
                        if (in_array(($data['status'] ?? null), ['batal', 'hangus'], true)) {
                            $history = json_decode($local->status_history ?? '[]', true) ?: [];
                            $at = $row['updated_at'] ?? now()->toIso8601String();
                            $cloudStatus = $data['status'];
                            $alreadyRecorded = collect($history)->contains(fn ($event) => ($event['status'] ?? null) === $cloudStatus && ($event['source'] ?? null) === 'cloud' && ($event['at'] ?? null) === $at);
                            if (! $alreadyRecorded) $history[] = ['status' => $cloudStatus, 'at' => $at, 'source' => 'cloud'];
                            $booking = Booking::findOrFail($local->id);
                            // Outlet wins over cloud cancellation/expiry for a visit already created.
                            // Cloud version may be newer, so advance from it
                            // before saving so the outlet-wins status is pushed with a higher version.
                            $booking->version = max((int) $booking->version, (int) ($row['version'] ?? 0));
                            $booking->update(['status' => $local->status, 'status_history' => $history]);
                            $n++;
                            continue;
                        } else {
                            continue;
                        }
                    }
                    $changed = ! $local || (int) ($row['version'] ?? 0) > (int) ($local->version ?? 0);
                    if ($local && ! $changed) continue;
                    // Status yang sudah maju di outlet (Hadir/Selesai/Tidak hadir) tidak dimundurkan oleh data cloud lama.
                    if ($local && in_array($local->status, ['hadir', 'selesai', 'tidak_hadir'], true) && ($data['status'] ?? null) !== $local->status) {
                        unset($data['status'], $data['status_history'], $data['version']);
                    }
                    DB::table($table)->updateOrInsert(['id' => $row['id']], $data);
                    // Spec 5.1: booking yang sampai di server outlet → Diterima cabang; status naik ke cloud lewat outbox.
                    $arrived = Booking::find($row['id']);
                    if ($arrived && $arrived->status === 'dipesan') $arrived->transitionTo('diterima', 'outlet');
                    if ($changed) {
                        \App\Core\Sync\BookingNotificationSync::notify($row, $outlet->id, ! $local);
                    }
                    $n++;
                    continue;
                }
                DB::table($table)->updateOrInsert(['id' => $row['id']], $data);   // lewati Syncable: bukan perubahan lokal
                $n++;
            }
        }
        DB::table('counters')->updateOrInsert(['key' => 'pull:last'], ['value' => now()->timestamp]);
        Cache::put('erp.cloud-online.'.$outlet->id, true, now()->addSeconds(20));
        $this->info("$n record master diterapkan.");

        return self::SUCCESS;
    }
}
