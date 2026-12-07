<?php

namespace App\Core\Queue;

use App\Core\Outlet\CurrentOutlet;
use App\Models\QueueEntry;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * K03 antrian per tahap. Aturan dari spec:
 * - satu nomor tetap untuk semua tahap (queue_code kunjungan);
 * - urut waktu masuk tahap (booking dan walk-in sama);
 * - Lewati = pindah ke paling bawah tahap itu, tanpa batas;
 * - paling banyak satu entri aktif per kunjungan per tahap.
 */
class StageQueue
{
    public static function enqueue(Visit $visit, string $stage): QueueEntry
    {
        return DB::transaction(function () use ($visit, $stage) {
            $active = QueueEntry::where('visit_id', $visit->id)->where('stage', $stage)->whereIn('status', QueueEntry::ACTIVE)->lockForUpdate()->first();
            if ($active) {
                return $active;
            }

            return QueueEntry::create([
                'outlet_id' => $visit->outlet_id, 'visit_id' => $visit->id, 'stage' => $stage,
                'queue_date' => $visit->visit_date->toDateString(), 'queue_code' => $visit->queue_code,
                'status' => 'waiting', 'position' => self::nextPosition($visit->outlet_id, $visit->visit_date->toDateString(), $stage),
            ]);
        });
    }

    /** Antrian hari ini untuk satu tahap, urut posisi panggil. */
    public static function today(string $stage)
    {
        return QueueEntry::with('visit.patient', 'visit.doctor')
            ->where('outlet_id', CurrentOutlet::id())->where('stage', $stage)->whereDate('queue_date', today())
            ->whereIn('status', QueueEntry::ACTIVE)->orderBy('position')->get();
    }

    /** Panggil entri menunggu paling atas. */
    public static function callNext(string $stage, string $room, int $userId): ?QueueEntry
    {
        return DB::transaction(function () use ($stage, $room, $userId) {
            $entry = QueueEntry::where('outlet_id', CurrentOutlet::id())->where('stage', $stage)->whereDate('queue_date', today())
                ->where('status', 'waiting')->orderBy('position')->lockForUpdate()->first();
            if (! $entry) {
                return null;
            }
            $entry->update(['status' => 'called', 'room' => $room, 'called_at' => now(), 'call_count' => $entry->call_count + 1, 'called_by' => $userId]);

            return $entry;
        });
    }

    public static function call(QueueEntry $entry, string $room, int $userId): QueueEntry
    {
        return self::transition($entry, ['waiting'], fn (QueueEntry $e) => [
            'status' => 'called', 'room' => $room, 'called_at' => now(), 'call_count' => $e->call_count + 1, 'called_by' => $userId,
        ]);
    }

    /** Panggil Ulang: status dan posisi tetap; waktu panggil diperbarui supaya layar mengumumkan lagi. */
    public static function recall(QueueEntry $entry, int $userId): QueueEntry
    {
        // 'serving': dokter sudah membuka Pemeriksaan tapi pasien belum masuk ruang (Spec Rekam Medis 2).
        return self::transition($entry, ['called', 'serving'], fn (QueueEntry $e) => ['called_at' => now(), 'call_count' => $e->call_count + 1, 'called_by' => $userId]);
    }

    /** Lewati: kembali Menunggu di posisi terakhir tahap itu. */
    public static function skip(QueueEntry $entry): QueueEntry
    {
        return self::transition($entry, ['called'], fn (QueueEntry $e) => [
            'status' => 'waiting', 'skip_count' => $e->skip_count + 1, 'room' => null,
            'position' => self::nextPosition($e->outlet_id, $e->queue_date->toDateString(), $e->stage),
        ]);
    }

    public static function startServing(QueueEntry $entry): QueueEntry
    {
        return self::transition($entry, ['called'], fn () => ['status' => 'serving', 'served_at' => now()]);
    }

    public static function finish(QueueEntry $entry): QueueEntry
    {
        return self::transition($entry, ['serving'], fn () => ['status' => 'done', 'done_at' => now()]);
    }

    /**
     * Selaraskan entri tahap dokter dengan status kunjungan yang diubah modul lain (RME).
     * Kunjungan batal menutup semua entri aktifnya.
     */
    public static function syncFromVisit(Visit $visit): void
    {
        $active = QueueEntry::where('visit_id', $visit->id)->whereIn('status', QueueEntry::ACTIVE);
        match ($visit->status) {
            'cancelled', 'no_show' => $active->update(['status' => 'cancelled', 'updated_at' => now()]),
            'in_exam' => $active->where('stage', 'doctor')->whereIn('status', ['waiting', 'called'])->update(['status' => 'serving', 'served_at' => now(), 'updated_at' => now()]),
            'done' => $active->where('stage', 'doctor')->update(['status' => 'done', 'done_at' => now(), 'updated_at' => now()]),
            default => null,
        };
    }

    private static function transition(QueueEntry $entry, array $from, callable $changes): QueueEntry
    {
        return DB::transaction(function () use ($entry, $from, $changes) {
            $locked = QueueEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, $from, true), 409, 'Status antrian '.$locked->queue_code.' sudah berubah ('.(QueueEntry::STATUS[$locked->status] ?? $locked->status).'). Muat ulang halaman.');
            $locked->update($changes($locked));

            return $locked;
        });
    }

    private static function nextPosition(string $outletId, string $date, string $stage): int
    {
        return CurrentOutlet::next("queue-pos:$outletId:$date:$stage");
    }
}
