<?php

namespace App\Core\Emergency;

use App\Core\Billing\RoomChargeService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\Admission;
use App\Models\Entity;
use App\Models\ErCase;
use App\Models\ErObservation;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Spec IGD & Observasi (K18): pendaftaran, triase, penanganan, observasi, disposisi, penutupan, penggabungan pasien. */
class ErService
{
    /** G1 Daftarkan ke IGD. */
    public static function register(array $d, User $by): ErCase
    {
        $known = ($d['identity_known'] ?? '') === '1';
        $errors = [];
        if (trim((string) ($d['complaint'] ?? '')) === '') $errors['complaint'] = 'Isi keluhan utama.';
        if (! in_array($d['sex'] ?? null, ['L', 'P'], true) && ! ($known && ! empty($d['patient_id']))) $errors['sex'] = 'Pilih jenis kelamin.';
        if (! isset(ErCase::ARRIVAL[$d['arrival_mode'] ?? ''])) $errors['arrival_mode'] = 'Pilih cara datang.';
        if ($known) {
            if (empty($d['patient_id'])) {
                if (trim((string) ($d['name'] ?? '')) === '') $errors['name'] = 'Isi nama pasien.';
                if (empty($d['birth_date'])) $errors['birth_date'] = 'Isi tanggal lahir.';
            }
        } elseif (! is_numeric($d['estimated_age'] ?? null) || (int) $d['estimated_age'] < 0) {
            $errors['estimated_age'] = 'Isi perkiraan umur pasien.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($d, $known, $by) {
            $outletId = CurrentOutlet::id();
            $outlet = CurrentOutlet::get();
            if ($known && ! empty($d['patient_id'])) {
                $patient = Patient::where('outlet_id', $outletId)->findOrFail($d['patient_id']);
                $patient = $patient->mergedInto ?? $patient;
            } elseif ($known) {
                $patient = Patient::create(['outlet_id' => $outletId, 'mrn' => $outlet->code.'-'.str_pad((string) CurrentOutlet::next('mrn:'.$outletId), 6, '0', STR_PAD_LEFT),
                    'name' => trim($d['name']), 'sex' => $d['sex'], 'birth_date' => $d['birth_date'], 'phone' => $d['escort_phone'] ?? null]);
            } else {
                // Pasien sementara: "Tanpa Nama L 01.32", No. RM T-0001 (Spec IGD 5.1).
                $patient = Patient::create(['outlet_id' => $outletId, 'mrn' => 'T-'.str_pad((string) CurrentOutlet::next('mrn-temp:'.$outletId), 4, '0', STR_PAD_LEFT),
                    'name' => 'Tanpa Nama '.$d['sex'].' '.now()->format('H.i'), 'sex' => $d['sex'], 'birth_date' => today()->subYears((int) $d['estimated_age'])->toDateString(),
                    'is_temporary' => true]);
            }

            // Penjamin default Umum (sementara); penjamin lain menunggu verifikasi, penanganan tidak tertahan (IG15).
            $payer = $d['payer_type'] ?? 'umum';
            $payerFields = $payer === 'umum' ? ['payer_type' => 'umum'] : ['payer_type' => 'umum', 'payer_requested' => $payer, 'payer_status' => 'pending'];
            $date = today()->toDateString();
            $key = "queue:$outletId:$date:igd";
            $no = CurrentOutlet::next($key);
            $used = (int) Visit::where('outlet_id', $outletId)->whereDate('visit_date', $date)->where('poli', 'igd')->max('queue_no');
            if ($no <= $used) {
                $no = $used + 1;
                DB::table('counters')->where('key', $key)->update(['value' => $no]);
            }
            $visit = Visit::create(['outlet_id' => $outletId, 'patient_id' => $patient->id, 'visit_date' => $date, 'poli' => 'igd', 'queue_no' => $no,
                'status' => 'registered', 'complaint' => trim($d['complaint']), 'registration_data' => ['er' => true, 'registered_by' => $by->id]] + $payerFields);

            return ErCase::create(['outlet_id' => $outletId, 'visit_id' => $visit->id, 'patient_id' => $patient->id, 'status' => 'triage_waiting',
                'arrival_mode' => $d['arrival_mode'], 'escort_name' => $d['escort_name'] ?? null, 'escort_phone' => $d['escort_phone'] ?? null, 'arrived_at' => now()]);
        });
    }

    /** Tanda vital wajib, kecuali ada alasan tidak bisa diukur. */
    public static function vitals(array $d, string $field = 'vitals'): array
    {
        $v = array_filter(array_map(fn ($x) => trim((string) $x), array_intersect_key((array) ($d['vitals'] ?? []), ErCase::VITALS)), fn ($x) => $x !== '');
        $reason = trim((string) ($d['vitals_reason'] ?? ''));
        if (! $v && $reason === '') {
            throw ValidationException::withMessages([$field => 'Isi tanda vital, atau tulis alasan tidak bisa diukur.']);
        }

        return ['vitals' => $v, 'vitals_reason' => $reason ?: null];
    }

    /** G2 Simpan Triase. Bisa disimpan tanpa identitas lengkap (bagian 8). */
    public static function triage(ErCase $case, array $d, User $by): void
    {
        abort_unless(in_array($case->status, ErCase::ACTIVE, true), 409, 'Kasus IGD sudah ditutup.');
        $errors = [];
        if (! isset(ErCase::CATEGORY[$d['category'] ?? ''])) $errors['category'] = 'Pilih kategori triase: Merah, Kuning, atau Hijau.';
        if (trim((string) ($d['complaint'] ?? '')) === '') $errors['complaint'] = 'Isi keluhan utama.';
        try {
            $vitals = self::vitals($d);
        } catch (ValidationException $e) {
            $errors += $e->errors();
            $vitals = [];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        DB::transaction(function () use ($case, $d, $by, $vitals) {
            $history = $case->category_history ?? [];
            if ($case->category !== $d['category']) {
                $history[] = ['from' => $case->category, 'to' => $d['category'], 'at' => now()->toDateTimeString(), 'by' => $by->name, 'reason' => $case->category ? 'Triase ulang' : 'Triase awal'];
            }
            $case->update(['category' => $d['category'], 'category_history' => $history, 'triaged_at' => now(), 'triaged_by' => $by->id,
                'triage' => $vitals + ['anamnesis' => trim((string) ($d['anamnesis'] ?? '')) ?: null],
                'status' => $case->status === 'triage_waiting' ? 'waiting_doctor' : $case->status]);
            $case->visit->update(['complaint' => trim($d['complaint']), 'triage_data' => $vitals['vitals'] + ['complaint' => trim($d['complaint']), 'notes' => trim((string) ($d['anamnesis'] ?? '')) ?: null, 'nurse_name' => $by->name, 'at' => now()->toDateTimeString()]]);
        });
    }

    /** G3 Ubah Kategori: alasan wajib, riwayat tersimpan. */
    public static function changeCategory(ErCase $case, ?string $category, ?string $reason, User $by): void
    {
        abort_unless(in_array($case->status, ErCase::ACTIVE, true), 409, 'Kasus IGD sudah ditutup.');
        $errors = [];
        if (! isset(ErCase::CATEGORY[$category ?? ''])) $errors['category'] = 'Pilih kategori triase: Merah, Kuning, atau Hijau.';
        if (trim((string) $reason) === '') $errors['reason'] = 'Isi alasan perubahan kategori.';
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if ($category === $case->category) {
            return;
        }
        $history = $case->category_history ?? [];
        $history[] = ['from' => $case->category, 'to' => $category, 'at' => now()->toDateTimeString(), 'by' => $by->name, 'reason' => trim($reason)];
        $case->update(['category' => $category, 'category_history' => $history]);
    }

    /** G4 Tangani. Pengecualian darurat: boleh sebelum triase (IG14). */
    public static function handle(ErCase $case, User $doctor): void
    {
        DB::transaction(function () use ($case, $doctor) {
            $locked = ErCase::whereKey($case->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['triage_waiting', 'waiting_doctor', 'handled', 'observation'], true), 409, 'Pasien ini sudah tidak aktif di IGD.');
            if ($locked->doctor_id && (int) $locked->doctor_id !== (int) $doctor->id && in_array($locked->status, ['handled', 'observation'], true)) {
                abort(409, 'Pasien sudah ditangani dokter lain.');
            }
            if (in_array($locked->status, ['triage_waiting', 'waiting_doctor'], true)) {
                $locked->update(['status' => 'handled', 'doctor_id' => $doctor->id, 'handled_at' => now()]);
            }
            $locked->visit->update(['status' => 'in_exam', 'doctor_id' => $doctor->id]);
        });
    }

    /** G6 Mulai Observasi. */
    public static function startObservation(ErCase $case): void
    {
        abort_unless($case->status === 'handled', 409, 'Observasi dimulai setelah pasien ditangani dokter.');
        $case->update(['status' => 'observation', 'observation_started_at' => now()]);
    }

    /** G7 Simpan Catatan observasi. */
    public static function observe(ErCase $case, array $d, User $by): ErObservation
    {
        abort_unless(in_array($case->status, ['handled', 'observation'], true), 409, 'Catatan observasi hanya untuk pasien yang sedang ditangani.');
        $vitals = self::vitals($d);

        return ErObservation::create(['er_case_id' => $case->id, 'vitals' => $vitals['vitals'] + ($vitals['vitals_reason'] ? ['reason' => $vitals['vitals_reason']] : []),
            'note' => trim((string) ($d['note'] ?? '')) ?: null, 'recorded_by' => $by->id, 'recorded_at' => now()]);
    }

    /** Validasi isian Disposisi (bagian 5.4 & 7). Mengembalikan [disposisi, data] atau pesan error per field. */
    public static function validateDisposition(array $d): array
    {
        $type = $d['disposition'] ?? '';
        if (! isset(ErCase::DISPOSITION[$type])) {
            return [null, [], ['disposition' => 'Pilih disposisi pasien.']];
        }
        $in = array_map(fn ($x) => is_string($x) ? trim($x) : $x, (array) ($d['dispo'] ?? []));
        $required = [
            'pulang' => ['condition' => 'Isi kondisi pasien saat pulang.'],
            'ranap' => ['reason' => 'Isi alasan rawat inap.', 'room_class' => 'Pilih kelas kamar yang diminta.'],
            'dirujuk' => ['hospital' => 'Isi RS tujuan rujukan.', 'reason' => 'Isi alasan rujukan.'],
            'meninggal' => ['time_of_death' => 'Isi waktu meninggal.', 'cause' => 'Isi sebab meninggal.'],
            'aps' => ['reason' => 'Isi alasan pulang paksa.', 'responsible' => 'Isi nama penanggung jawab yang menandatangani pernyataan.',
                'signed' => 'Centang bahwa pernyataan menolak tindakan sudah ditandatangani.'],
        ][$type];
        $errors = [];
        foreach ($required as $k => $msg) {
            if (($in[$k] ?? '') === '' || ($in[$k] ?? null) === null) {
                $errors["dispo.$k"] = $msg;
            }
        }
        if ($type === 'ranap' && empty($errors) && ! self::freeRoom($in['room_class'])) {
            $errors['dispo.room_class'] = 'Kamar penuh. Pilih Rujuk ke RS atau Observasi.';
        }

        return [$type, array_intersect_key($in, array_flip(['condition', 'reason', 'room_class', 'hospital', 'time_of_death', 'cause', 'responsible', 'signed'])), $errors];
    }

    public static function freeRoom(?string $class): ?Entity
    {
        if (! Schema::hasTable('e_rooms')) {
            return null;
        }

        return Entity::for('rooms')->newQuery()->where('is_active', true)->where('status', 'available')
            ->when($class, fn ($q) => $q->where('class', $class))->orderBy('code')->first();
    }

    /** G9 Tetapkan Disposisi (dipanggil setelah RME terkunci, dalam transaksi finalize). */
    public static function dispose(ErCase $case, string $type, array $data): void
    {
        $case->update(['status' => $type, 'disposition' => $type, 'disposition_data' => $data, 'disposed_at' => now()]);
        if ($type === 'ranap') {
            // Spec Rawat Inap 20: disposisi Rawat Inap membuat Permintaan Kamar; pasien menunggu di IGD sampai diterima.
            \App\Core\Inpatient\InpatientService::request($case->patient, 'igd', ['reason' => $data['reason'], 'room_class' => $data['room_class']], auth()->user(), $case->visit, $case->doctor_id ?? auth()->id());
        }
        if ($type === 'dirujuk') {
            // Surat rujukan (K10) memakai isian rujukan di RME.
            $c = $case->visit->consultation;
            $c?->update(['referral' => array_filter(['to' => $data['hospital'], 'reason' => $data['reason']] + ($c->referral ?? []))]);
        }
    }

    /**
     * Disposisi ulang tanpa membuka RME (sudah terkunci):
     *  - permintaan kamar ditolak → dokter IGD memilih Rujuk ke RS atau kembali Observasi (Spec Rawat Inap 6);
     *  - pasien yang kembali Observasi → disposisi apa pun.
     */
    public static function redispose(ErCase $case, array $d): void
    {
        $rejected = $case->status === 'ranap' && \App\Models\RoomRequest::where('visit_id', $case->visit_id)->latest()->value('status') === 'rejected';
        $backToObs = $case->status === 'observation' && $case->visit->consultation?->status === 'final';
        $noRequest = $case->status === 'ranap' && ! \App\Models\RoomRequest::where('visit_id', $case->visit_id)->exists();
        abort_unless($rejected || $backToObs || $noRequest, 409, 'Disposisi ulang hanya setelah permintaan kamar ditolak.');
        $choice = $d['disposition'] ?? '';
        if ($rejected && ! in_array($choice, ['dirujuk', 'observation'], true)) {
            throw ValidationException::withMessages(['disposition' => 'Pilih Rujuk ke RS atau Observasi.']);
        }
        if ($choice === 'observation') {
            $case->update(['status' => 'observation', 'observation_started_at' => $case->observation_started_at ?? now(), 'disposition' => null, 'disposition_data' => null, 'disposed_at' => null]);

            return;
        }
        [$type, $data, $errors] = self::validateDisposition($d);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        DB::transaction(function () use ($case, $type, $data) {
            self::dispose($case, $type, $data);
            self::closeIfSettled(Invoice::where('visit_id', $case->visit_id)->firstOrFail());
        });
    }

    /** Pulang / Dirujuk / Pulang paksa / Meninggal → Selesai saat tagihan Lunas atau Tertunda disetujui. */
    public static function closeIfSettled(Invoice $invoice): void
    {
        if (! Schema::hasTable('er_cases') || ! ($invoice->status === 'paid' || $invoice->deferred_at)) {
            return;
        }
        ErCase::where('visit_id', $invoice->visit_id)->whereIn('status', ['pulang', 'dirujuk', 'meninggal', 'aps'])->get()
            ->each(fn (ErCase $c) => $c->update(['status' => 'done', 'closed_at' => now()]));
    }

    /** G12 Gabungkan pasien sementara ke pasien asli: semua data pindah; No. RM sementara tetap menunjuk ke pasien asli (C46, tanpa hapus). */
    public static function merge(Patient $temp, Patient $target, User $by): void
    {
        abort_unless($temp->is_temporary && ! $temp->merged_into_id, 409, 'Hanya pasien sementara yang bisa digabungkan.');
        abort_if($temp->id === $target->id || $target->is_temporary, 422, 'Pilih data pasien asli.');
        DB::transaction(function () use ($temp, $target, $by) {
            $moved = [];
            foreach (Schema::getTableListing() as $table) {
                $table = str_contains($table, '.') ? Str::afterLast($table, '.') : $table;
                if ($table === 'patients' || ! Schema::hasColumn($table, 'patient_id')) {
                    continue;
                }
                if ($n = DB::table($table)->where('patient_id', $temp->id)->update(['patient_id' => $target->id])) {
                    $moved[$table] = $n;
                }
            }
            $temp->update(['merged_into_id' => $target->id, 'is_active' => false]);
            $target->update(['temp_mrn' => trim(($target->temp_mrn ? $target->temp_mrn.',' : '').$temp->mrn, ',')]);
            DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'actor_sync_uuid' => $by->sync_uuid, 'user_id' => $by->id, 'outlet_id' => CurrentOutlet::id(),
                'entity' => 'patients', 'entity_id' => (string) $target->id, 'action' => 'patient_merged',
                'changes' => json_encode(['from' => $temp->mrn, 'to' => $target->mrn, 'moved' => $moved], JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
        });
    }

    /** Identitas diketahui, pasien baru: data dilengkapi lalu menjadi pasien biasa dengan No. RM baru. */
    public static function complete(Patient $temp, array $d, User $by): void
    {
        abort_unless($temp->is_temporary && ! $temp->merged_into_id, 409, 'Hanya pasien sementara yang bisa dilengkapi.');
        $outlet = CurrentOutlet::get();
        $old = $temp->mrn;
        $temp->update(['name' => $d['name'], 'birth_date' => $d['birth_date'], 'sex' => $d['sex'], 'nik' => $d['nik'] ?? null, 'phone' => $d['phone'] ?? null,
            'is_temporary' => false, 'temp_mrn' => $old, 'mrn' => $outlet->code.'-'.str_pad((string) CurrentOutlet::next('mrn:'.$outlet->id), 6, '0', STR_PAD_LEFT)]);
        DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'actor_sync_uuid' => $by->sync_uuid, 'user_id' => $by->id, 'outlet_id' => CurrentOutlet::id(),
            'entity' => 'patients', 'entity_id' => (string) $temp->id, 'action' => 'temp_patient_completed',
            'changes' => json_encode(['from' => $old, 'to' => $temp->mrn], JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    /** Pasien hasil pencarian No. RM: No. RM sementara yang sudah digabung menunjuk ke pasien asli. */
    public static function resolveMrn(string $mrn): ?Patient
    {
        $p = Patient::where('outlet_id', CurrentOutlet::id())->where('mrn', $mrn)->first()
            ?? Patient::where('outlet_id', CurrentOutlet::id())->where('temp_mrn', 'like', "%$mrn%")->get()->first(fn ($x) => in_array($mrn, explode(',', $x->temp_mrn), true));

        return $p?->mergedInto ?? $p;
    }

    /** Dokter jaga IGD hari ini (jadwal poli igd, C30). */
    public static function dutyDoctors(): \Illuminate\Support\Collection
    {
        return Entity::for('doctor_schedules')->newQuery()->where('outlet_id', CurrentOutlet::id())->where('poli', 'igd')
            ->where('weekday', (string) today()->dayOfWeekIso)->where('is_active', true)->get();
    }
}
