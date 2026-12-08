<?php

namespace App\Core\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menerapkan record dari outlet ke tabel cloud (hanya tabel yang diizinkan).
 * Spec Sinkronisasi §8:
 *  - owner/append: versi lama diabaikan (hanya pemilik yang mengubah)
 *  - latest (dua arah): bila cloud sudah berubah sejak versi outlet, yang terbaru menang menurut jam cloud saat diterima
 *    (seri → versi lebih tinggi). Data yang kalah disimpan di sync_conflicts.
 */
class UpApplier
{
    public static function allowed(string $table): bool
    {
        if (in_array($table, config('erp.sync_up', []), true)) {
            return true;
        }

        return str_starts_with($table, 'e_') && (config('entities.'.substr($table, 2).'.up') ?? false);
    }

    public static function apply(string $table, array $payload, int $version, ?string $outletId = null): bool
    {
        if (! self::allowed($table) || ! Schema::hasTable($table) || empty($payload['id'])) {
            return false;
        }
        $columns = Schema::getColumnListing($table);
        $data = array_intersect_key($payload, array_flip($columns));
        // Pasien yang sudah digabung: data baru dari outlet diarahkan ke data utama (§9).
        if (isset($data['patient_id']) && $table !== 'patients' && ($main = DB::table('patients')->where('id', $data['patient_id'])->value('merged_into_id'))) {
            // Dicatat di snapshot gabung supaya ikut kembali bila gabung dibatalkan (PT-6).
            $dup = DB::table('patient_duplicates')->where('patient_id', $data['patient_id'])->where('status', 'merged')->first();
            if ($dup && Schema::hasColumn($table, 'id')) {
                $snap = json_decode($dup->snapshot ?? '{}', true) ?: [];
                $snap['moved'][$table] = array_values(array_unique(array_merge($snap['moved'][$table] ?? [], [$payload['id']])));
                DB::table('patient_duplicates')->where('id', $dup->id)->update(['snapshot' => json_encode($snap)]);
            }
            $data['patient_id'] = $main;
        }
        $existing = DB::table($table)->where('id', $payload['id'])->first();
        // §9: NIK sama dengan pasien lain (NIK unik di cloud) → disimpan tanpa NIK lalu digabung otomatis oleh PatientMatcher.
        if ($table === 'patients' && ! empty($data['nik']) && DB::table('patients')->where('nik', $data['nik'])->where('id', '!=', $payload['id'])->exists()) {
            $data['nik'] = null;
        }
        $rule = SyncRules::for($table);
        if ($existing && $rule['conflict'] === 'append') {
            return false;
        }
        if ($existing && (int) ($existing->version ?? 0) >= $version) {
            if ($rule['conflict'] !== 'latest') {
                return false;   // versi lama tidak menimpa yang baru
            }
            // Dua arah: cloud berubah setelah outlet mengambil versinya. "Terbaru" = jam cloud saat diterima (PT-1).
            $cloudAt = isset($existing->updated_at) ? strtotime((string) $existing->updated_at) : 0;
            $outletWins = now()->timestamp > $cloudAt || (now()->timestamp === $cloudAt && $version > (int) $existing->version);
            $winnerVersion = max((int) $existing->version, $version) + 1;
            DB::table('sync_conflicts')->insert(['outlet_id' => $outletId, 'entity' => $table, 'entity_id' => (string) $payload['id'],
                'winner' => $outletWins ? 'local' : 'cloud', 'winning_version' => $outletWins ? $winnerVersion : (int) $existing->version,
                'losing_version' => $outletWins ? (int) $existing->version : $version,
                'losing_payload' => json_encode($outletWins ? (array) $existing : $payload, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
            if (! $outletWins) {
                return false;
            }
            // Versi dinaikkan di atas keduanya supaya perubahan pemenang turun lagi ke outlet.
            $data['version'] = $winnerVersion;
        }
        if (in_array('updated_at', $columns, true)) {
            $data['updated_at'] = now();   // jam cloud saat diterima
        }
        if (isset($data['merged_into_id']) && $existing && $existing->merged_into_id && ! $data['merged_into_id']) {
            $data['merged_into_id'] = $existing->merged_into_id;   // gabung di cloud tidak dibatalkan oleh data outlet lama
        }
        $existing ? DB::table($table)->where('id', $payload['id'])->update($data) : DB::table($table)->insert($data);
        if ($existing && $table === 'e_doctor_schedules') {
            // Spec Integrasi PT-4: jadwal diubah Admin Outlet di lokal → booking online yang terdampak dibatalkan di cloud.
            app(\App\Core\Booking\BookingScheduleService::class)->cancelUnconverted((string) $payload['id'], empty($payload['is_active']) ? 'Jadwal praktik ditiadakan' : 'Jadwal praktik berubah');
        }
        if (isset($winnerVersion)) {
            ChangeLog::record($table, (string) $payload['id']);   // versi pemenang turun lagi ke outlet
        }

        return true;
    }
}
