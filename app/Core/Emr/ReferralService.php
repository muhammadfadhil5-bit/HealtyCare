<?php

namespace App\Core\Emr;

use App\Core\Billing\BillingService;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\StageQueue;
use App\Models\Consultation;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Referral;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Spec Rujukan (K10): dibuat dokter, ditagih kasir, diserahkan pendaftaran. */
class ReferralService
{
    public const FIELDS = ['kind', 'facility_id', 'specialty', 'dx', 'reason', 'findings', 'therapy', 'urgency', 'target_poli'];

    private static function fail(array $errors): never
    {
        throw ValidationException::withMessages($errors);
    }

    /** Isian form dokter → draf rujukan di RME (ikut disimpan sebagai draf). Null bila tidak dirujuk. */
    public static function normalize(?array $in): ?array
    {
        $in = array_map(fn ($v) => is_string($v) ? trim($v) : $v, (array) $in);
        $kind = $in['kind'] ?? '';
        if (! in_array($kind, ['keluar', 'internal'], true)) {
            // Form lama (tujuan/poli/catatan bebas) tetap terbaca di riwayat.
            $legacy = array_filter(array_intersect_key($in, array_flip(['to', 'poli', 'note'])));

            return $legacy ?: null;
        }
        if ($kind === 'internal' && array_key_exists('internal_reason', $in)) {
            $in['reason'] = $in['internal_reason'];
        }
        $d = array_intersect_key($in, array_flip(self::FIELDS));
        if ($kind === 'keluar') {
            $f = ! empty($d['facility_id']) ? Entity::for('facilities')->newQuery()->where('is_active', true)->find($d['facility_id']) : null;
            $d['facility_id'] = $f?->id;
            // Ringkasan untuk riwayat Rekam Medis (flag "Dirujuk").
            $d['to'] = $f?->name;
            $d['poli'] = config('erp.referral_specialties')[$d['specialty'] ?? ''] ?? null;
        } else {
            $d['to'] = 'Internal';
            $d['poli'] = CurrentOutlet::polis()[$d['target_poli'] ?? ''] ?? null;
        }
        $d['note'] = $d['reason'] ?? null;

        return $d;
    }

    /** Pesan error Spec bagian 8. */
    public static function errors(?array $r): array
    {
        if (! $r || ! in_array($r['kind'] ?? '', ['keluar', 'internal'], true)) {
            return [];
        }
        $e = [];
        if ($r['kind'] === 'internal') {
            if (empty($r['poli'])) $e['referral.target_poli'] = 'Pilih poli tujuan.';
            if (blank($r['reason'] ?? null)) $e['referral.reason'] = 'Isi alasan rujuk.';

            return $e;
        }
        if (empty($r['facility_id'])) $e['referral.facility_id'] = 'Pilih faskes tujuan rujukan.';
        if (empty($r['poli'])) $e['referral.specialty'] = 'Pilih poli atau spesialis tujuan.';
        if (! self::parseDx($r['dx'] ?? null)) $e['referral.dx'] = 'Pilih diagnosa ICD-10 untuk rujukan.';
        if (blank($r['reason'] ?? null)) $e['referral.reason'] = 'Isi alasan rujuk.';
        if (blank($r['findings'] ?? null)) $e['referral.findings'] = 'Isi hasil pemeriksaan.';
        if (blank($r['therapy'] ?? null)) $e['referral.therapy'] = 'Isi terapi yang sudah diberikan, atau tulis "Belum ada terapi".';
        if (! isset(Referral::URGENCY[$r['urgency'] ?? ''])) $e['referral.urgency'] = 'Pilih tingkat kegawatan.';

        return $e;
    }

    public static function parseDx($dx): ?array
    {
        if (is_array($dx)) {
            return ! empty($dx['icd10']) ? $dx : null;
        }

        return blank($dx) ? null : \App\Modules\Emr\Http\ConsultationController::parseDiagnosis((string) $dx);
    }

    /** Isian awal: hasil pemeriksaan dari S, O dan hasil penunjang tervalidasi; terapi dari resep dan tindakan. */
    public static function defaults(Visit $visit, Consultation $c, $results): array
    {
        $findings = collect([$c->subjective ? 'S: '.$c->subjective : null, $c->objective ? 'O: '.$c->objective : null])
            ->merge(collect($results)->where('final', true)->map(fn ($r) => "{$r['kind']} {$r['name']}: {$r['text']}"))->filter()->join("\n");
        $therapy = collect($c->prescriptions ?? [])->map(fn ($p) => trim($p['drug_name'].' '.($p['qty'] ?? '').' '.($p['instruction'] ?? $p['dosage'] ?? '')))
            ->merge(Tariff::whereIn('id', array_column($c->procedures ?? [], 'tariff_id'))->where('category', '!=', 'konsultasi')->pluck('name'))->filter()->join("\n");
        $primary = collect($c->diagnoses ?? [])->firstWhere('primary', true) ?? ($c->diagnoses[0] ?? null);

        return ['findings' => $findings, 'therapy' => $therapy, 'dx' => $primary ? $primary['icd10'].' · '.$primary['name'] : ''];
    }

    /** Selesai Periksa (RJ1): rujukan tersimpan, biaya rujukan masuk tagihan, status awal. */
    public static function createOnFinalize(Visit $visit, Consultation $c, Invoice $invoice): ?Referral
    {
        $d = $c->referral;
        if (! $d || ! in_array($d['kind'] ?? '', ['keluar', 'internal'], true)) {
            return null;
        }
        $internal = $d['kind'] === 'internal';
        $r = Referral::create(['outlet_id' => $visit->outlet_id, 'visit_id' => $visit->id, 'patient_id' => $visit->patient_id, 'doctor_id' => $c->doctor_id,
            'number' => 'RJ/'.now()->format('ymd').'/'.str_pad((string) CurrentOutlet::next('rj:'.$visit->outlet_id.':'.now()->format('ymd')), 4, '0', STR_PAD_LEFT),
            'kind' => $d['kind'], 'facility_id' => $internal ? null : $d['facility_id'], 'facility_name' => $internal ? null : $d['to'],
            'specialty' => $internal ? $d['target_poli'] : $d['specialty'], 'dx' => $internal ? null : self::parseDx($d['dx']), 'reason' => $d['reason'],
            'findings' => $internal ? null : $d['findings'], 'therapy' => $internal ? null : $d['therapy'], 'urgency' => $internal ? null : $d['urgency'],
            'payer_type' => $visit->payer_type ?? 'umum', 'verify_token' => Str::random(32),
            // PT-5: rujukan internal cukup poli, tanpa syarat lunas dan tanpa biaya.
            'status' => $internal ? 'ready' : (($visit->payer_type === 'bpjs') ? 'awaiting_bpjs' : 'awaiting_payment')]);
        if (! $internal && ($fee = Tariff::where('code', config('erp.referral_fee_code'))->where('is_active', true)->first())) {
            BillingService::addItem($invoice, $fee->id, $fee->name, 1, (float) $fee->price, 'layanan', $fee->code);
        }
        BillingService::recalc($invoice);

        return $r->fresh();
    }

    /** Dipanggil setiap tagihan dihitung ulang: Lunas / ditanggung penuh → Siap diambil (RJ2). */
    public static function sync(Invoice $invoice): void
    {
        if (! $invoice->visit_id || ! \Illuminate\Support\Facades\Schema::hasTable('referrals') || $invoice->status !== 'paid') {
            return;
        }
        Referral::where('visit_id', $invoice->visit_id)->where('status', 'awaiting_payment')->get()->each(fn ($r) => $r->update(['status' => 'ready']));
    }

    public static function invoicePaid(Referral $r): bool
    {
        return Invoice::where('visit_id', $r->visit_id)->value('status') === 'paid';
    }

    /** PT-1 belum diputuskan: sementara nomor rujukan BPJS diinput manual di pendaftaran (RJ3). */
    public static function setBpjsNumber(Referral $r, ?string $no, User $by): void
    {
        $no = trim((string) $no);
        if ($no === '') self::fail(['bpjs_no' => 'Isi nomor rujukan BPJS.']);
        abort_unless($r->kind === 'keluar' && $r->payer_type === 'bpjs', 409, 'Bukan rujukan BPJS.');
        $status = $r->status === 'awaiting_bpjs' ? (self::invoicePaid($r) ? 'ready' : 'awaiting_payment') : $r->status;
        $r->update(['bpjs_no' => $no, 'status' => $status]);
    }

    /** Serahkan & Cetak (RJ5) dan Serahkan Revisi (RJ8). */
    public static function handOver(Referral $r, array $d, User $by): Referral
    {
        abort_unless($r->kind === 'keluar', 409, 'Rujukan internal didaftarkan ke poli tujuan, bukan dicetak.');
        if ($r->status === 'awaiting_bpjs' || ($r->payer_type === 'bpjs' && blank($r->bpjs_no))) self::fail(['handover' => 'Nomor rujukan BPJS belum ada. Surat belum bisa diserahkan.']);
        if ($r->status === 'awaiting_payment' || ! self::invoicePaid($r)) self::fail(['handover' => 'Tagihan belum lunas. Arahkan pasien ke kasir dulu.']);
        abort_unless(in_array($r->status, Referral::HANDABLE, true), 409, 'Surat ini sudah diserahkan. Gunakan Cetak Salinan.');
        $d = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $d);
        $e = [];
        if (strcasecmp(str_replace([' ', '-'], '', (string) ($d['ticket'] ?? '')), str_replace('-', '', $r->visit->queue_code)) !== 0) $e['ticket'] = 'Nomor tiket tidak cocok dengan rujukan ini.';
        if (empty($d['birth_date']) || optional($r->patient->birth_date)->format('Y-m-d') !== date('Y-m-d', strtotime($d['birth_date']))) $e['birth_date'] = 'Tanggal lahir tidak cocok. Surat tidak bisa diserahkan.';
        $picker = $d['picker'] ?? '';
        if (! in_array($picker, ['pasien', 'keluarga'], true)) $e['picker'] = 'Pilih pengambil: Pasien atau Keluarga.';
        if ($picker === 'keluarga' && (blank($d['picker_name'] ?? null) || blank($d['picker_relation'] ?? null))) $e['picker_name'] = 'Isi nama dan hubungan pengambil dengan pasien.';
        if ($e) self::fail($e);

        return DB::transaction(function () use ($r, $d, $by, $picker) {
            $revision = $r->status === 'needs_revision';
            $pickup = ['at' => now()->toDateTimeString(), 'by' => $by->id, 'by_name' => $by->name, 'picker' => $picker,
                'name' => $picker === 'keluarga' ? $d['picker_name'] : $r->patient->name, 'relation' => $picker === 'keluarga' ? $d['picker_relation'] : 'Pasien', 'revision' => $r->revision];
            $r->update(['status' => $revision ? 'handed_revision' : 'handed', 'handed_at' => now(), 'handed_by' => $by->id,
                'original_printed_at' => $r->original_printed_at ?? now(), 'pickups' => array_merge($r->pickups ?? [], [$pickup])]);
            self::log($r, $revision || $r->revision > 0 ? 'referral_printed_revision' : 'referral_printed_original', $pickup);

            return $r;
        });
    }

    /** Cetak Salinan (RJ6): surat asli hanya sekali; berikutnya selalu "SALINAN ke-N". */
    public static function copy(Referral $r, User $by): int
    {
        abort_unless($r->original_printed_at, 409, 'Surat asli belum diserahkan. Gunakan Serahkan & Cetak.');
        $r->increment('copies');
        self::log($r, 'referral_printed_copy', ['copy' => $r->copies, 'by_name' => $by->name]);

        return $r->copies;
    }

    /** Daftarkan ke Poli Tujuan (RJ9): kunjungan baru, nomor tiket tetap. */
    public static function registerInternal(Referral $r, User $by): Visit
    {
        abort_unless($r->kind === 'internal' && $r->status === 'ready', 409, 'Rujukan internal ini sudah didaftarkan.');

        return DB::transaction(function () use ($r) {
            $from = $r->visit;
            $v = Visit::create(['outlet_id' => $from->outlet_id, 'patient_id' => $from->patient_id, 'visit_date' => today(), 'poli' => $r->specialty,
                'queue_no' => $from->queue_no, 'ticket_code' => $from->queue_code, 'status' => 'triage_waiting', 'complaint' => 'Rujukan internal: '.$r->reason,
                'payer_type' => $from->payer_type, 'payer_status' => $from->payer_status]);
            StageQueue::enqueue($v, 'triage');
            $r->update(['status' => 'registered', 'new_visit_id' => $v->id]);

            return $v;
        });
    }

    /** Addendum koreksi rujukan (RJ7): versi lama disimpan sebagai tidak berlaku. */
    public static function revise(Referral $r, array $in, User $doctor): Referral
    {
        abort_unless($r->kind === 'keluar', 409, 'Koreksi addendum hanya untuk rujukan keluar.');
        $old = array_intersect_key($r->toArray(), array_flip(['facility_id', 'facility_name', 'specialty', 'dx', 'reason', 'findings', 'therapy', 'urgency', 'revision']));
        $cur = ['kind' => 'keluar', 'facility_id' => $r->facility_id, 'specialty' => $r->specialty, 'dx' => $r->dx ? $r->dx['icd10'].' · '.$r->dx['name'] : '',
            'reason' => $r->reason, 'findings' => $r->findings, 'therapy' => $r->therapy, 'urgency' => $r->urgency];
        $d = self::normalize(array_merge($cur, array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $in), fn ($v) => $v !== null && $v !== '')));
        if ($e = self::errors($d)) self::fail($e);
        $status = match ($r->status) {
            'ready', 'ready_revision' => 'ready_revision',
            'handed', 'handed_revision', 'needs_revision' => 'needs_revision',
            default => $r->status,
        };
        $r->update(['facility_id' => $d['facility_id'], 'facility_name' => $d['to'], 'specialty' => $d['specialty'], 'dx' => self::parseDx($d['dx']),
            'reason' => $d['reason'], 'findings' => $d['findings'], 'therapy' => $d['therapy'], 'urgency' => $d['urgency'],
            'revision' => $r->revision + 1, 'status' => $status, 'history' => array_merge($r->history ?? [], [$old + ['superseded_at' => now()->toDateTimeString(), 'by' => $doctor->name]])]);

        return $r;
    }

    /** Log cetak dan penyerahan (C37). */
    public static function log(Referral $r, string $action, array $data): void
    {
        $actor = auth()->user();
        DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'actor_sync_uuid' => $actor?->sync_uuid, 'user_id' => $actor?->id,
            'outlet_id' => $r->outlet_id, 'entity' => 'referrals', 'entity_id' => (string) $r->id, 'action' => $action,
            'changes' => json_encode($data + ['number' => $r->number], JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    /** Surat yang perlu diambil pasien di pendaftaran (status kunjungan "Ambil surat"). */
    public static function pickupPending(string $visitId): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('referrals')
            && Referral::where('visit_id', $visitId)->where('kind', 'keluar')->whereIn('status', Referral::HANDABLE)->exists();
    }
}
