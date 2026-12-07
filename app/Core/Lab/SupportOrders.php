<?php

namespace App\Core\Lab;

use App\Core\Billing\BillingService;
use App\Core\Billing\CoverageService;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\StageQueue;
use App\Models\Consultation;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\QueueEntry;
use App\Models\RadOrder;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Order lab/radiologi dari Selesai Periksa sampai siap dikerjakan (Spec Laboratorium dan Radiologi 6.1 L1–L2, 6.2 R1–R2, 9).
 *  - Umum: semua order Menunggu bayar; setelah seluruh tagihan kunjungan lunas → siap dan masuk antrian.
 *  - BPJS/asuransi ditanggung penuh: langsung siap.
 *  - Ada yang tidak ditanggung: Menunggu bayar sampai bagian pasien lunas.
 */
class SupportOrders
{
    public const ROOM = ['lab' => 'Laboratorium', 'rad' => 'Radiologi'];

    /** Apakah order dari konsultasi ini perlu ke kasir dulu? */
    public static function needsPaymentFirst(Visit $visit, array $orders): bool
    {
        // Spec IGD 10: aturan "Umum bayar dulu" tidak berlaku untuk order dari IGD.
        // Spec Rawat Inap 8.4: juga tidak berlaku untuk pasien rawat inap.
        if (in_array($visit->poli, ['igd', 'ranap'], true) || \App\Models\Admission::where('visit_id', $visit->id)->where('status', 'admitted')->exists()) {
            return false;
        }
        foreach (['lab' => \App\Models\Entity::for('lab_tests'), 'rad' => \App\Models\Entity::for('rad_exams')] as $type => $model) {
            foreach ($orders[$type] ?? [] as $id) {
                $m = $model->newQuery()->find($id);
                if ($m && ! CoverageService::fullyCovered($visit, 'tindakan', $m->code, (float) $m->price)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Selama order dibuat, recalc per baris tagihan tidak boleh melepas order sebelum semua baris masuk. */
    private static bool $placing = false;

    public static function place(Visit $visit, Consultation $c, Invoice $invoice): void
    {
        self::$placing = true;
        try {
            self::doPlace($visit, $c, $invoice);
        } finally {
            self::$placing = false;
        }
    }

    private static function doPlace(Visit $visit, Consultation $c, Invoice $invoice): void
    {
        $doctor = $visit->doctor ?? auth()->user();
        $common = ['outlet_id' => $visit->outlet_id, 'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'ordered_at' => today()->toDateString(),
            'doctor_id' => $c->doctor_id, 'doctor_name' => \App\Models\User::find($c->doctor_id)?->name ?? $doctor?->name, 'is_active' => true];
        $payFirst = self::needsPaymentFirst($visit, $c->orders ?? []);

        foreach ($c->orders['lab'] ?? [] as $id) {
            if (! $t = LabTest::find($id)) {
                continue;
            }
            LabOrder::create($common + ['test_id' => $t->id, 'test_name' => $t->name, 'unit' => $t->unit, 'ref_range' => $t->ref_range, 'sample_type' => $t->sample_type,
                'covered' => CoverageService::fullyCovered($visit, 'tindakan', $t->code, (float) $t->price), 'status' => $payFirst ? 'awaiting_payment' : 'awaiting_sample']);
            BillingService::addItem($invoice, null, "Lab: {$t->name}", 1, (float) $t->price, 'tindakan', $t->code);
        }
        foreach ($c->orders['rad'] ?? [] as $id) {
            if (! $e = \App\Models\Entity::for('rad_exams')->newQuery()->find($id)) {
                continue;
            }
            RadOrder::create($common + ['exam_id' => $e->id, 'exam_name' => $e->name,
                'covered' => CoverageService::fullyCovered($visit, 'tindakan', $e->code, (float) $e->price), 'status' => $payFirst ? 'awaiting_payment' : 'awaiting_exam']);
            BillingService::addItem($invoice, null, "Radiologi: {$e->name}", 1, (float) $e->price, 'tindakan', $e->code);
        }
        if (! $payFirst) {
            self::markReady($visit);
        }
    }

    /** Dipanggil setiap tagihan dihitung ulang: bila bagian pasien sudah lunas, order Menunggu bayar dilepas ke antrian. */
    public static function releaseIfPaid(Invoice $invoice): void
    {
        if (self::$placing || $invoice->status === 'void' || ! $invoice->visit_id) {
            return;
        }
        $waiting = LabOrder::where('visit_id', $invoice->visit_id)->where('status', 'awaiting_payment')->exists()
            || RadOrder::where('visit_id', $invoice->visit_id)->where('status', 'awaiting_payment')->exists();
        if (! $waiting) {
            return;
        }
        $due = $invoice->due;
        if ($invoice->paid + 0.001 >= $due) {
            $visit = Visit::find($invoice->visit_id);
            LabOrder::where('visit_id', $visit->id)->where('status', 'awaiting_payment')->get()->each(fn ($o) => $o->update(['status' => 'awaiting_sample']));
            RadOrder::where('visit_id', $visit->id)->where('status', 'awaiting_payment')->get()->each(fn ($o) => $o->update(['status' => 'awaiting_exam']));
            self::markReady($visit);
        }
    }

    /** Order siap dikerjakan: catat waktu siap dan masukkan pasien ke Antrian Lab / Radiologi (nomor tiket sama). */
    public static function markReady(Visit $visit): void
    {
        DB::transaction(function () use ($visit) {
            $lab = LabOrder::where('visit_id', $visit->id)->where('status', 'awaiting_sample')->whereNull('ready_at')->get();
            $lab->each(fn ($o) => $o->update(['ready_at' => now()]));
            if (LabOrder::where('visit_id', $visit->id)->where('status', 'awaiting_sample')->exists()) {
                self::enqueue($visit, 'lab');
            }
            $rad = RadOrder::where('visit_id', $visit->id)->whereIn('status', ['awaiting_exam', 'scheduled'])->whereNull('ready_at')->get();
            $rad->each(fn ($o) => $o->update(['ready_at' => now()]));
            if (RadOrder::where('visit_id', $visit->id)->where('status', 'awaiting_exam')->exists()) {
                self::enqueue($visit, 'rad');
            }
        });
    }

    /** Antrian lab/radiologi memakai tanggal hari ini (pasien bisa datang kembali setelah hari kunjungan). */
    private static function enqueue(Visit $visit, string $stage): QueueEntry
    {
        $active = QueueEntry::where('visit_id', $visit->id)->where('stage', $stage)->whereIn('status', QueueEntry::ACTIVE)->first();
        if ($active) {
            return $active;
        }
        $pos = (int) QueueEntry::where('outlet_id', $visit->outlet_id)->whereDate('queue_date', today())->where('stage', $stage)->max('position') + 1;

        return QueueEntry::create(['outlet_id' => $visit->outlet_id, 'visit_id' => $visit->id, 'stage' => $stage, 'queue_date' => today()->toDateString(),
            'queue_code' => $visit->queue_code, 'status' => 'waiting', 'position' => $pos]);
    }

    /** Selesai di tahap penunjang (sampel diambil / pemeriksaan dimulai): entri antrian ditutup. */
    public static function leaveQueue(Visit $visit, string $stage): void
    {
        QueueEntry::where('visit_id', $visit->id)->where('stage', $stage)->whereIn('status', QueueEntry::ACTIVE)
            ->update(['status' => 'done', 'done_at' => now(), 'updated_at' => now()]);
    }

    /** Status bayar untuk kolom antrian: Lunas / Ditanggung / Belum dibayar. */
    public static function payLabel($orders): string
    {
        if ($orders->contains('status', 'awaiting_payment')) {
            return 'Belum dibayar';
        }

        return $orders->every(fn ($o) => $o->covered) ? 'Ditanggung' : 'Lunas';
    }

    /** Penanda hasil dari nilai rujukan dan batas kritis master (bagian 10). */
    /** Parameter Darah Lengkap (dewasa) [asumsi: rentang umum, belum dibedakan jenis kelamin/usia]. */
    public const CBC = [
        ['code' => 'HB', 'name' => 'Hemoglobin', 'unit' => 'g/dL', 'ref_low' => 12, 'ref_high' => 16, 'crit_low' => 7, 'crit_high' => 20],
        ['code' => 'LEU', 'name' => 'Leukosit', 'unit' => '10³/µL', 'ref_low' => 4, 'ref_high' => 10, 'crit_low' => 2, 'crit_high' => 30],
        ['code' => 'ERI', 'name' => 'Eritrosit', 'unit' => '10⁶/µL', 'ref_low' => 4, 'ref_high' => 5.5, 'crit_low' => null, 'crit_high' => null],
        ['code' => 'HCT', 'name' => 'Hematokrit', 'unit' => '%', 'ref_low' => 37, 'ref_high' => 48, 'crit_low' => 20, 'crit_high' => 60],
        ['code' => 'PLT', 'name' => 'Trombosit', 'unit' => '10³/µL', 'ref_low' => 150, 'ref_high' => 400, 'crit_low' => 50, 'crit_high' => 1000],
    ];

    public static function flag(?LabTest $t, $value): ?string
    {
        if (! $t || ! $t->numeric) {
            return null;
        }

        return self::flagRange($t->only(['ref_low', 'ref_high', 'crit_low', 'crit_high']), $value);
    }

    /** Penanda satu nilai angka terhadap rentang {ref_low, ref_high, crit_low, crit_high}. */
    public static function flagRange(array $r, $value): ?string
    {
        if ($value === null || $value === '' || ! is_numeric(str_replace(',', '.', (string) $value))) {
            return null;
        }
        $v = (float) str_replace(',', '.', (string) $value);
        if ((isset($r['crit_low']) && $v < (float) $r['crit_low']) || (isset($r['crit_high']) && $v > (float) $r['crit_high'])) {
            return 'kritis';
        }
        if (isset($r['ref_low']) && $v < (float) $r['ref_low']) {
            return 'rendah';
        }
        if (isset($r['ref_high']) && $v > (float) $r['ref_high']) {
            return 'tinggi';
        }

        return 'normal';
    }

    public static function refText(array $c): string
    {
        $n = fn ($x) => rtrim(rtrim(number_format((float) $x, 2, ',', '.'), '0'), ',');

        return isset($c['ref_low'], $c['ref_high']) ? $n($c['ref_low']).'–'.$n($c['ref_high']) : (isset($c['ref_high']) ? '≤ '.$n($c['ref_high']) : (isset($c['ref_low']) ? '≥ '.$n($c['ref_low']) : ''));
    }

    /**
     * Hasil panel: nilai per parameter → [baris parameter, ringkasan teks, penanda keseluruhan].
     * Penanda keseluruhan: Kritis bila ada yang kritis, lalu Rendah/Tinggi pertama, Normal bila semua normal (null bila belum ada nilai).
     */
    public static function panelResult(LabTest $t, array $values): array
    {
        $rows = [];
        foreach ($t->components as $c) {
            $v = trim((string) ($values[$c['code']] ?? ''));
            $rows[] = ['code' => $c['code'], 'name' => $c['name'], 'value' => $v === '' ? null : $v, 'unit' => $c['unit'] ?? null, 'ref' => self::refText($c), 'flag' => self::flagRange($c, $v)];
        }
        $filled = collect($rows)->whereNotNull('value');
        $flag = $filled->isEmpty() ? null : ($filled->contains('flag', 'kritis') ? 'kritis' : ($filled->first(fn ($r) => in_array($r['flag'], ['rendah', 'tinggi'], true))['flag'] ?? 'normal'));
        $summary = $filled->map(fn ($r) => $r['name'].' '.$r['value'].($r['unit'] ? ' '.$r['unit'] : '').(in_array($r['flag'], ['rendah', 'tinggi', 'kritis'], true) ? ' ('.\App\Core\Support\LabStatus::FLAGS[$r['flag']].')' : ''))->join('; ');

        return [$rows, $summary ?: null, $flag];
    }

    public static function sampleCode(): string
    {
        $day = now()->format('Ymd');

        return 'LAB-'.$day.'-'.str_pad((string) CurrentOutlet::next('lab-sample:'.CurrentOutlet::id().':'.$day), 4, '0', STR_PAD_LEFT);
    }
}
