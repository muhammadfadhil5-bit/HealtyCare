<?php

namespace App\Core\Sync;

use App\Core\Finance\Closing;
use App\Models\Outlet;
use App\Models\SatusehatSubmission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Spec Sinkronisasi §6: penerima data naik di cloud (dipakai HTTP /api/sync/push dan WebSocket Reverb).
 * Setiap data dibalas ack: applied | deferred | failed | rejected.
 */
class SyncGateway
{
    public const MSG_OUTLET = 'Data bukan milik outlet ini dan ditolak.';

    public const MSG_CLOUD = 'Data ini dikelola pusat; perubahan dari outlet ditolak.';

    /** @return array{acks: array, missing_seq: array} */
    public static function receive(Outlet $outlet, array $records, array $stats = []): array
    {
        $acks = [];
        $appliedKeys = [];
        foreach ($records as $r) {
            $ack = self::one($outlet, $r);
            $acks[] = $ack;
            if ($ack['status'] === 'applied') {
                $appliedKeys[] = $r['entity'].':'.$r['entity_id'];
            }
        }
        // §6.4: setiap data yang applied → coba ulang data deferred yang menunggunya.
        self::retryDeferred($outlet, $appliedKeys);

        try {
            \App\Core\Finance\AutoJournal::run(); // Spec Keuangan: jurnal otomatis langsung saat data tersinkron
        } catch (\Throwable $e) {
            report($e);
        }

        $missing = self::trackSeq($outlet, array_values(array_filter(array_map(fn ($r) => isset($r['seq']) ? (int) $r['seq'] : null, $records))));
        self::recordState($outlet, $stats, array_column($records, 'entity'));

        return ['acks' => $acks, 'missing_seq' => $missing];
    }

    private static function one(Outlet $outlet, array $r): array
    {
        $ack = ['entity' => $r['entity'], 'entity_id' => (string) $r['entity_id'], 'version' => (int) $r['version'], 'seq' => $r['seq'] ?? null];
        $key = ['outlet_id' => $outlet->id, 'entity' => $r['entity'], 'entity_id' => (string) $r['entity_id'], 'version' => (int) $r['version']];
        $existing = DB::table('sync_inbox')->where($key)->first();
        // Kirim dua kali (ack pertama hilang): cloud tidak menyimpan dobel, ack tetap applied/rejected.
        if ($existing && in_array($existing->status, ['applied', 'rejected'], true)) {
            return $ack + ['status' => $existing->status, 'error' => $existing->error];
        }
        if (! $existing) {
            DB::table('sync_inbox')->insert($key + ['payload' => json_encode($r['payload']), 'seq' => $r['seq'] ?? null, 'status' => 'deferred',
                'depends_on' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        [$status, $error, $dependsOn] = self::process($outlet, $r);
        DB::table('sync_inbox')->where($key)->update(['status' => $status, 'error' => $error, 'depends_on' => $dependsOn,
            'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);

        return $ack + ['status' => $status, 'error' => $error];
    }

    /** @return array{0:string,1:?string,2:?string} [status, error, depends_on] */
    private static function process(Outlet $outlet, array $r): array
    {
        $table = $r['entity'];
        $payload = $r['payload'];
        // §13: outlet_id di payload wajib sama dengan outlet pemilik token.
        if (isset($payload['outlet_id']) && $payload['outlet_id'] !== null && (string) $payload['outlet_id'] !== (string) $outlet->id) {
            self::audit($outlet, 'sync_rejected_outlet', $table, (string) $r['entity_id'], ['payload_outlet' => $payload['outlet_id']]);

            return ['rejected', self::MSG_OUTLET, null];
        }
        if (SyncRules::cloudOwned($table)) {
            self::audit($outlet, 'sync_rejected_owner', $table, (string) $r['entity_id'], []);

            return ['failed', self::MSG_CLOUD, null];
        }

        try {
            return DB::transaction(function () use ($outlet, $r, $table, $payload) {
                // §6.4: induk belum ada di cloud → tunda.
                foreach (SyncRules::for($table)['parents'] as $col => $parent) {
                    if (! empty($payload[$col]) && Schema::hasTable($parent) && ! DB::table($parent)->where('id', $payload[$col])->exists()) {
                        return ['deferred', 'Menunggu data '.self::label($parent).' dari outlet.', $parent.':'.$payload[$col]];
                    }
                }
                // §10: data yang punya lampiran baru applied setelah lampirannya lengkap.
                foreach ($payload['_files'] ?? [] as $f) {
                    if (! FileChunks::complete((string) ($f['file_id'] ?? ''))) {
                        return ['deferred', 'Menunggu lampiran '.($f['name'] ?? '').' dari outlet.', 'file:'.($f['file_id'] ?? '')];
                    }
                }
                self::applySpecial($outlet, $r) || UpApplier::apply($table, $payload, (int) $r['version'], $outlet->id);
                if ($table === 'patients') {
                    PatientMatcher::check((string) $payload['id'], $payload['nik'] ?? null);
                }
                self::satusehat($outlet, $r);
                // §6.3/§11: data untuk periode yang sudah ditutup → tetap disimpan, jurnal menjadi pengecualian Finance.
                $dateCol = SyncRules::for($table)['date'] ?? null;
                if ($dateCol && ! empty($payload[$dateCol]) && Closing::isClosed(Carbon::parse($payload[$dateCol])->format('Y-m'))) {
                    $tgl = Carbon::parse($payload[$dateCol])->translatedFormat('j F Y');

                    return ['rejected', "Data tanggal {$tgl} masuk ke periode yang sudah ditutup dan diteruskan ke Finance.", null];
                }

                return ['applied', null, null];
            });
        } catch (\Throwable $e) {
            report($e);

            return ['failed', Str::limit($e->getMessage(), 300), null];
        }
    }

    public static function retryDeferred(Outlet $outlet, array $keys): void
    {
        for ($round = 0; $keys && $round < 5; $round++) {
            $waiting = DB::table('sync_inbox')->where('outlet_id', $outlet->id)->where('status', 'deferred')->whereIn('depends_on', $keys)->orderBy('seq')->orderBy('id')->get();
            $keys = [];
            foreach ($waiting as $w) {
                $ack = self::one($outlet, ['entity' => $w->entity, 'entity_id' => $w->entity_id, 'version' => $w->version, 'seq' => $w->seq, 'payload' => json_decode($w->payload, true)]);
                if ($ack['status'] === 'applied') {
                    $keys[] = $w->entity.':'.$w->entity_id;
                }
            }
        }
    }

    /** Lampiran lengkap → data yang menunggunya diterapkan. */
    public static function fileCompleted(Outlet $outlet, string $fileId): void
    {
        self::retryDeferred($outlet, ['file:'.$fileId]);
    }

    /** §6.5: simpan last_seq; kembalikan nomor urut yang terlewat (cloud meminta kirim ulang). */
    private static function trackSeq(Outlet $outlet, array $seqs): array
    {
        $state = self::state($outlet);
        $last = (int) $state->last_seq;
        $known = DB::table('sync_inbox')->where('outlet_id', $outlet->id)->where('seq', '>', $last)->pluck('seq')->map(fn ($s) => (int) $s)->flip();
        while (isset($known[$last + 1])) {
            $last++;
        }
        DB::table('outlet_sync_state')->where('outlet_id', $outlet->id)->update(['last_seq' => $last, 'updated_at' => now()]);
        $max = $seqs ? max($seqs) : 0;
        $missing = [];
        for ($s = $last + 1; $s < $max && count($missing) < 500; $s++) {
            if (! isset($known[$s])) {
                $missing[] = $s;
            }
        }

        return $missing;
    }

    public static function state(Outlet $outlet): object
    {
        if (! DB::table('outlet_sync_state')->where('outlet_id', $outlet->id)->exists()) {
            DB::table('outlet_sync_state')->insert(['outlet_id' => $outlet->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return DB::table('outlet_sync_state')->where('outlet_id', $outlet->id)->first();
    }

    /** Statistik antrean lokal + versi aplikasi untuk Monitoring (§14). */
    public static function recordState(Outlet $outlet, array $stats, array $entities = []): void
    {
        self::state($outlet);
        $upd = ['updated_at' => now()];
        foreach (['pending', 'deferred', 'failed', 'stuck'] as $k) {
            if (array_key_exists($k, $stats)) {
                $upd[$k] = (int) $stats[$k];
            }
        }
        if (array_key_exists('oldest_pending_at', $stats)) {
            $upd['oldest_pending_at'] = $stats['oldest_pending_at'] ? Carbon::parse($stats['oldest_pending_at']) : null;
        }
        if (! empty($stats['last_backup_at'])) {
            $upd['last_backup_at'] = Carbon::parse($stats['last_backup_at']);
        }
        if (! empty($stats['app_version'])) {
            $upd['app_version'] = (string) $stats['app_version'];
        }
        if (! empty($stats['transport'])) {
            $upd['transport'] = $stats['transport'] === 'realtime' ? 'realtime' : 'periodic';
            if ($upd['transport'] === 'realtime') {
                $upd['ws_seen_at'] = now();
            }
        }
        DB::table('outlet_sync_state')->where('outlet_id', $outlet->id)->update($upd);
        // Spec Integrasi §8: "data lengkap sampai" saat antrean outlet kosong.
        \App\Core\Integration\IntegrationService::recordPush($outlet, $entities, (int) ($stats['pending'] ?? 0));
        $outlet->forceFill(['last_seen_at' => now()])->save();
    }

    private static function satusehat(Outlet $outlet, array $r): void
    {
        if ($r['entity'] !== 'encounters' || ($r['payload']['status'] ?? null) !== 'finished') {
            return;
        }
        $s = SatusehatSubmission::firstOrCreate(
            ['outlet_id' => $outlet->id, 'source_type' => 'encounter', 'source_id' => $r['entity_id'], 'source_version' => $r['version']],
            ['payload' => $r['payload'], 'status' => SatusehatSubmission::PENDING]
        );
        if ($s->wasRecentlyCreated) {
            \App\Modules\Satusehat\Jobs\SubmitToSatusehat::dispatch($s->id);
        }
    }

    /** Aturan khusus yang sudah ada: akun staf (password terbaru menang), audit, audit reset password. */
    private static function applySpecial(Outlet $outlet, array $r): bool
    {
        $p = $r['payload'];
        if ($r['entity'] === 'password_reset_audits') {
            $target = DB::table('users')->where('sync_uuid', $p['user_sync_uuid'] ?? '')->first();
            $actor = DB::table('users')->where('sync_uuid', $p['actor_sync_uuid'] ?? '')->first();
            if ($target) {
                $p['user_id'] = $target->id;
                $p['actor_id'] = $actor?->id;
                unset($p['id'], $p['outlet_id']);
                DB::table('password_reset_audits')->insertOrIgnore(array_intersect_key($p, array_flip(Schema::getColumnListing('password_reset_audits'))));
            }

            return true;
        }
        if ($r['entity'] === 'audit_logs') {
            $actor = DB::table('users')->where('sync_uuid', $p['actor_sync_uuid'] ?? '')->first();
            if ($actor) {
                $p['user_id'] = $actor->id;
                unset($p['id']);
                DB::table('audit_logs')->insertOrIgnore(array_intersect_key($p, array_flip(Schema::getColumnListing('audit_logs'))));
            }

            return true;
        }
        if ($r['entity'] === 'users') {
            if (($p['account_type'] ?? 'OUTLET') !== 'OUTLET' || ($p['outlet_id'] ?? null) !== $outlet->id) {
                return true;
            }
            $existingUser = DB::table('users')->where('sync_uuid', $p['sync_uuid'] ?? '')->first() ?? DB::table('users')->where('email', $p['email'] ?? '')->first();
            if ($existingUser && ($existingUser->password_changed_at ?? null) && ($p['password_changed_at'] ?? null) && $existingUser->password_changed_at >= $p['password_changed_at']) {
                foreach (['password', 'password_changed_at', 'must_change_password', 'failed_login_attempts', 'is_locked'] as $k) {
                    $p[$k] = $existingUser->{$k};
                }
            }
            $userData = array_intersect_key($p, array_flip(Schema::getColumnListing('users')));
            if ($existingUser) {
                $userData = array_intersect_key($userData, array_flip(['sync_uuid', 'name', 'contact', 'password', 'must_change_password', 'failed_login_attempts', 'is_locked', 'password_changed_at', 'updated_at']));
                DB::table('users')->where('id', $existingUser->id)->update($userData);
            } else {
                unset($userData['id']);
                DB::table('users')->insert($userData);
            }

            return true;
        }

        return $r['entity'] === 'encounters';   // kunjungan selesai hanya diteruskan ke SATUSEHAT
    }

    private static function label(string $table): string
    {
        return ['invoices' => 'tagihan', 'visits' => 'kunjungan', 'patients' => 'pasien', 'payments' => 'pembayaran'][$table] ?? str_replace(['e_', '_'], ['', ' '], $table);
    }

    public static function audit(?Outlet $outlet, string $action, string $entity, string $id, array $changes): void
    {
        DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'outlet_id' => $outlet?->id, 'entity' => $entity, 'entity_id' => $id, 'action' => $action,
            'changes' => json_encode($changes + ['ip' => request()?->ip()], JSON_UNESCAPED_UNICODE), 'category' => 'security', 'created_at' => now()]);
    }
}
