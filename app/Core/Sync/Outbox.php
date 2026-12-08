<?php

namespace App\Core\Sync;

use App\Core\Outlet\CurrentOutlet;
use Illuminate\Support\Facades\DB;

/**
 * Spec Sinkronisasi §6.1: satu baris outbox per perubahan, berisi seq (naik per outlet), prioritas (§5), dan induk.
 * Semua penulisan ke sync_outbox lewat kelas ini.
 */
class Outbox
{
    public static function add(string $entity, string $id, int $version, array $payload): void
    {
        DB::table('sync_outbox')->insert([
            'entity' => $entity,
            'entity_id' => $id,
            'version' => $version,
            'payload' => json_encode($payload),
            'status' => 'pending',
            'seq' => CurrentOutlet::next('sync:seq'),
            'priority' => SyncRules::priority($entity),
            'depends_on' => SyncRules::dependsOn($entity, $payload),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * §6.2: ambil pending urut prioritas lalu seq; induk yang belum terkirim ikut lebih dulu walau prioritasnya lebih rendah.
     * Maksimal N data atau B byte per kiriman (PT-4).
     */
    public static function batch(?int $max = null, ?int $maxBytes = null): \Illuminate\Support\Collection
    {
        $max ??= (int) config('sync.batch_records', 100);
        $maxBytes ??= (int) config('sync.batch_bytes', 512 * 1024);
        $picked = [];
        $bytes = 0;
        $add = function ($row) use (&$picked, &$bytes, $max, $maxBytes) {
            if (isset($picked[$row->id]) || count($picked) >= $max) {
                return false;
            }
            $size = strlen((string) $row->payload) + 120;
            if ($picked && $bytes + $size > $maxBytes) {
                return false;
            }
            $picked[$row->id] = $row;
            $bytes += $size;

            return true;
        };
        $candidates = DB::table('sync_outbox')->where('status', 'pending')->orderBy('priority')->orderByRaw('COALESCE(seq, id)')->orderBy('id')->limit($max * 3)->get();
        foreach ($candidates as $row) {
            // Induk dulu (rantai pendek: tagihan → kunjungan → pasien).
            $chain = [];
            $dep = $row->depends_on;
            for ($i = 0; $dep && $i < 5; $i++) {
                [$table, $pid] = explode(':', $dep, 2);
                $parent = DB::table('sync_outbox')->where('status', 'pending')->where('entity', $table)->where('entity_id', $pid)->orderBy('version')->first();
                if (! $parent) {
                    break;
                }
                array_unshift($chain, $parent);
                $dep = $parent->depends_on;
            }
            foreach ($chain as $p) {
                $add($p);
            }
            if (! $add($row) && count($picked) >= $max) {
                break;
            }
        }

        return collect(array_values($picked));
    }

    public static function message(object $row): array
    {
        return ['entity' => $row->entity, 'entity_id' => $row->entity_id, 'version' => (int) $row->version, 'seq' => $row->seq ? (int) $row->seq : null,
            'payload' => json_decode($row->payload, true)];
    }

    /** §6.3: terapkan ack dari cloud ke outbox lokal. Data tanpa ack tetap pending (dikirim ulang). */
    public static function applyAcks(array $acks, array $missingSeq = []): array
    {
        $count = ['applied' => 0, 'deferred' => 0, 'failed' => 0, 'rejected' => 0, 'stuck' => 0];
        foreach ($acks as $a) {
            $q = fn () => DB::table('sync_outbox')->where('entity', $a['entity'])->where('entity_id', (string) $a['entity_id'])->where('version', (int) $a['version'])->where('status', 'pending');
            $status = $a['status'] ?? 'failed';
            if (in_array($status, ['applied', 'rejected'], true)) {
                $q()->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => $a['error'] ?? null, 'updated_at' => now()]);
            } elseif ($status === 'deferred') {
                $q()->update(['last_error' => $a['error'] ?? 'Menunggu data induk.', 'updated_at' => now()]);
            } else {
                foreach ($q()->get() as $row) {
                    $attempts = $row->attempts + 1;
                    $stuck = $attempts >= (int) config('sync.stuck_after', 5);
                    DB::table('sync_outbox')->where('id', $row->id)->update(['attempts' => $attempts, 'last_error' => $a['error'] ?? 'Gagal diterapkan di pusat.',
                        'status' => $stuck ? 'stuck' : 'pending', 'updated_at' => now()]);
                    $count['stuck'] += $stuck ? 1 : 0;
                }
            }
            $count[$status] = ($count[$status] ?? 0) + 1;
        }
        // §6.5: cloud melihat celah nomor urut → kirim ulang data yang sudah ditandai terkirim.
        if ($missingSeq) {
            DB::table('sync_outbox')->whereIn('seq', $missingSeq)->where('status', 'sent')->update(['status' => 'pending', 'updated_at' => now()]);
        }

        return $count;
    }

    /** Ringkasan antrean lokal yang dilaporkan ke cloud untuk monitoring (§14). */
    public static function stats(): array
    {
        $by = DB::table('sync_outbox')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $deferred = DB::table('sync_outbox')->where('status', 'pending')->where('last_error', 'like', 'Menunggu%')->count();
        $failed = DB::table('sync_outbox')->where('status', 'pending')->where('attempts', '>', 0)->count();
        $last = DB::table('counters')->where('key', 'backup:last')->value('value');

        return ['pending' => (int) ($by['pending'] ?? 0), 'deferred' => $deferred, 'failed' => $failed, 'stuck' => (int) ($by['stuck'] ?? 0),
            'oldest_pending_at' => DB::table('sync_outbox')->where('status', 'pending')->min('created_at'),
            'last_backup_at' => $last ? date('c', (int) $last) : null];
    }
}
