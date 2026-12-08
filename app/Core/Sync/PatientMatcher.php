<?php

namespace App\Core\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Spec Sinkronisasi §9: pasien ganda di cloud.
 *  - NIK sama → otomatis digabung ke pasien yang lebih dulu dibuat.
 *  - Tanpa NIK, nama + tanggal lahir + jenis kelamin sama (PT-5) → calon ganda untuk Pendaftaran outlet asal.
 *  - Gabung bisa dibatalkan oleh Pendaftaran outlet asal (PT-6).
 */
class PatientMatcher
{
    public static function check(string $patientId, ?string $nik = null): void
    {
        $p = DB::table('patients')->where('id', $patientId)->first();
        if (! $p || $p->merged_into_id || ($p->is_temporary ?? false)) {
            return;
        }
        $others = DB::table('patients')->where('id', '!=', $p->id)->whereNull('merged_into_id');
        $nik = $p->nik ?: $nik;
        if (! empty($nik)) {
            $twin = (clone $others)->where('nik', $nik)->orderBy('created_at')->first();
            if ($twin) {
                [$main, $second] = strcmp((string) $twin->created_at, (string) $p->created_at) <= 0 ? [$twin, $p] : [$p, $twin];
                if (! DB::table('patient_duplicates')->where('patient_id', $second->id)->where('candidate_id', $main->id)->whereIn('status', ['merged', 'rejected'])->exists()) {
                    $id = self::candidate($second, $main, 'nik');
                    self::merge($id, null);
                }
            }

            return;
        }
        $twins = (clone $others)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($p->name))])->where('birth_date', $p->birth_date)->where('sex', $p->sex)->get();
        foreach ($twins as $t) {
            [$main, $second] = strcmp((string) $t->created_at, (string) $p->created_at) <= 0 ? [$t, $p] : [$p, $t];
            self::candidate($second, $main, 'identitas');
        }
    }

    private static function candidate(object $second, object $main, string $reason): string
    {
        $existing = DB::table('patient_duplicates')->where('patient_id', $second->id)->where('candidate_id', $main->id)->first();
        if ($existing) {
            return $existing->id;
        }
        $id = (string) Str::uuid();
        DB::table('patient_duplicates')->insert(['id' => $id, 'outlet_id' => $second->outlet_id, 'patient_id' => $second->id, 'candidate_id' => $main->id,
            'reason' => $reason, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** Daftar calon ganda yang menunggu keputusan Pendaftaran outlet asal. */
    public static function pending(?string $outletId)
    {
        return DB::table('patient_duplicates as d')->join('patients as a', 'a.id', '=', 'd.patient_id')->join('patients as b', 'b.id', '=', 'd.candidate_id')
            ->when($outletId, fn ($q) => $q->where('d.outlet_id', $outletId))->whereIn('d.status', ['pending', 'merged'])
            ->orderByRaw("CASE WHEN d.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('d.created_at')->limit(200)
            ->get(['d.id', 'd.status', 'd.reason', 'd.outlet_id', 'd.created_at', 'a.name as new_name', 'a.mrn as new_mrn', 'a.birth_date', 'a.sex', 'a.nik as new_nik',
                'b.name as main_name', 'b.mrn as main_mrn', 'b.nik as main_nik', 'b.outlet_id as main_outlet']);
    }

    /** Gabung: kunjungan, tagihan, RME pasien kedua dipindah ke data utama; pasien kedua ditandai merged_into. */
    public static function merge(string $dupId, ?int $userId): void
    {
        DB::transaction(function () use ($dupId, $userId) {
            $d = DB::table('patient_duplicates')->where('id', $dupId)->lockForUpdate()->first();
            abort_unless($d && $d->status === 'pending', 409, 'Calon ganda sudah diputuskan.');
            $second = DB::table('patients')->where('id', $d->patient_id)->first();
            $main = DB::table('patients')->where('id', $d->candidate_id)->first();
            $moved = [];
            foreach (self::patientTables() as $table) {
                $ids = DB::table($table)->where('patient_id', $second->id)->pluck(Schema::hasColumn($table, 'id') ? 'id' : 'patient_id')->all();
                if ($ids) {
                    DB::table($table)->where('patient_id', $second->id)->update(['patient_id' => $main->id]);
                    $moved[$table] = $ids;
                }
            }
            $oldMrn = trim(($main->temp_mrn ? $main->temp_mrn.',' : '').$second->mrn, ',');
            DB::table('patients')->where('id', $second->id)->update(['merged_into_id' => $main->id, 'is_active' => false, 'version' => (int) $second->version + 1, 'updated_at' => now()]);
            DB::table('patients')->where('id', $main->id)->update(['temp_mrn' => $oldMrn, 'version' => (int) $main->version + 1, 'updated_at' => now()]);
            DB::table('patient_duplicates')->where('id', $dupId)->update(['status' => 'merged', 'snapshot' => json_encode(['moved' => $moved, 'mrn' => $second->mrn, 'main_temp_mrn' => $main->temp_mrn]),
                'decided_by' => $userId, 'decided_at' => now(), 'updated_at' => now()]);
            self::audit($userId, $d->outlet_id, $main->id, 'patient_merged', ['from' => $second->mrn, 'to' => $main->mrn, 'reason' => $d->reason, 'auto' => $userId === null]);
            // Perubahan dikirim turun ke kedua outlet.
            foreach (array_unique(array_filter([$second->outlet_id, $main->outlet_id])) as $o) {
                ChangeLog::record('patients', $second->id, $o);
                ChangeLog::record('patients', $main->id, $o);
            }
        });
    }

    public static function reject(string $dupId, int $userId): void
    {
        $d = DB::table('patient_duplicates')->where('id', $dupId)->first();
        abort_unless($d && $d->status === 'pending', 409, 'Calon ganda sudah diputuskan.');
        DB::table('patient_duplicates')->where('id', $dupId)->update(['status' => 'rejected', 'decided_by' => $userId, 'decided_at' => now(), 'updated_at' => now()]);
        self::audit($userId, $d->outlet_id, $d->patient_id, 'patient_not_duplicate', ['candidate' => $d->candidate_id]);
    }

    /** PT-6: batal gabung oleh Pendaftaran outlet asal. */
    public static function undo(string $dupId, int $userId): void
    {
        DB::transaction(function () use ($dupId, $userId) {
            $d = DB::table('patient_duplicates')->where('id', $dupId)->lockForUpdate()->first();
            abort_unless($d && $d->status === 'merged', 409, 'Hanya penggabungan yang bisa dibatalkan.');
            $snap = json_decode($d->snapshot ?? '{}', true);
            foreach ($snap['moved'] ?? [] as $table => $ids) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->whereIn(Schema::hasColumn($table, 'id') ? 'id' : 'patient_id', $ids)->update(['patient_id' => $d->patient_id]);
                }
            }
            $second = DB::table('patients')->where('id', $d->patient_id)->first();
            $main = DB::table('patients')->where('id', $d->candidate_id)->first();
            DB::table('patients')->where('id', $d->patient_id)->update(['merged_into_id' => null, 'is_active' => true, 'version' => (int) $second->version + 1, 'updated_at' => now()]);
            DB::table('patients')->where('id', $d->candidate_id)->update(['temp_mrn' => $snap['main_temp_mrn'] ?? null, 'version' => (int) $main->version + 1, 'updated_at' => now()]);
            DB::table('patient_duplicates')->where('id', $dupId)->update(['status' => 'undone', 'decided_by' => $userId, 'decided_at' => now(), 'updated_at' => now()]);
            self::audit($userId, $d->outlet_id, $d->candidate_id, 'patient_merge_undone', ['mrn' => $snap['mrn'] ?? null]);
            foreach (array_unique(array_filter([$second->outlet_id, $main->outlet_id])) as $o) {
                ChangeLog::record('patients', $second->id, $o);
                ChangeLog::record('patients', $main->id, $o);
            }
        });
    }

    private static function patientTables(): array
    {
        $out = [];
        foreach (Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? Str::afterLast($table, '.') : $table;
            if (! in_array($table, ['patients', 'patient_duplicates'], true) && Schema::hasColumn($table, 'patient_id')) {
                $out[] = $table;
            }
        }

        return $out;
    }

    private static function audit(?int $userId, ?string $outletId, string $patientId, string $action, array $changes): void
    {
        DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'user_id' => $userId, 'outlet_id' => $outletId, 'entity' => 'patients', 'entity_id' => $patientId,
            'action' => $action, 'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }
}
