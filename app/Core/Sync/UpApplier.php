<?php

namespace App\Core\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Menerapkan record dari outlet ke tabel cloud (hanya tabel yang diizinkan). Versi lebih lama diabaikan. */
class UpApplier
{
    public static function allowed(string $table): bool
    {
        if (in_array($table, config('erp.sync_up', []), true)) {
            return true;
        }

        return str_starts_with($table, 'e_') && (config('entities.'.substr($table, 2).'.up') ?? false);
    }

    public static function apply(string $table, array $payload, int $version): bool
    {
        if (! self::allowed($table) || ! Schema::hasTable($table) || empty($payload['id'])) {
            return false;
        }
        $data = array_intersect_key($payload, array_flip(Schema::getColumnListing($table)));
        $existing = DB::table($table)->where('id', $payload['id'])->first();
        if ($existing && (int) ($existing->version ?? 0) >= $version) {
            return false;
        }
        $existing ? DB::table($table)->where('id', $payload['id'])->update($data) : DB::table($table)->insert($data);
        if ($existing && $table === 'e_doctor_schedules') {
            // Spec Integrasi PT-4: jadwal diubah Admin Outlet di lokal → booking online yang terdampak dibatalkan di cloud.
            app(\App\Core\Booking\BookingScheduleService::class)->cancelUnconverted((string) $payload['id'], empty($payload['is_active']) ? 'Jadwal praktik ditiadakan' : 'Jadwal praktik berubah');
        }

        return true;
    }
}
