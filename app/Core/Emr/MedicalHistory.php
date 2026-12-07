<?php

namespace App\Core\Emr;

use App\Core\Outlet\CurrentOutlet;
use App\Core\Outlet\ModuleResolver;
use App\Models\Dispensing;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use App\Modules\Emr\Http\ConsultationController;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Riwayat pemeriksaan lintas kunjungan (Spec Rekam Medis). Satu sumber untuk Rekam Medis, Pemeriksaan, dan triase. */
class MedicalHistory
{
    /** Kunjungan pasien di cabang ini yang punya RME (Terkunci, atau Draf = "Sedang diperiksa"), terbaru di atas. */
    public static function query(Patient $patient, ?string $exceptVisitId = null)
    {
        return Visit::with(['consultation', 'doctor'])->where('outlet_id', CurrentOutlet::id())->where('patient_id', $patient->id)
            ->whereHas('consultation')->whereNotIn('status', ['cancelled', 'no_show'])
            ->when($exceptVisitId, fn ($q) => $q->where('id', '!=', $exceptVisitId))
            ->orderByDesc('visit_date')->orderByDesc('created_at');
    }

    public static function locked(Visit $v): bool
    {
        return $v->consultation?->status === 'final';
    }

    /** Ringkas satu kunjungan menjadi data siap tampil. */
    public static function entry(Visit $v, ?Collection $results = null): array
    {
        $c = $v->consultation;
        $dx = collect($c?->diagnoses ?? []);
        $primary = $dx->firstWhere('primary', true) ?? $dx->first();
        $tariffs = Tariff::whereIn('id', collect($c?->procedures ?? [])->pluck('tariff_id'))->get()->keyBy('id');
        $disp = Dispensing::where('visit_id', $v->id)->first();
        $drugs = collect($c?->prescriptions ?? [])->map(function ($rx, $i) use ($disp) {
            $line = collect($disp?->lines ?? [])->first(fn ($l) => ($l['drug_name'] ?? null) === ($rx['drug_name'] ?? null)) ?? ($disp?->lines[$i] ?? null);
            $sub = $line && ! empty($line['substituted']);

            return ['name' => $rx['drug_name'] ?? '', 'qty' => $rx['qty'] ?? null, 'instruction' => $rx['instruction'] ?? '',
                'given' => $sub ? $line['item_name'] : null, 'reason' => $sub ? ($line['reason'] ?? null) : null];
        });
        $results ??= ConsultationController::supportResults([$v->id], app(ModuleResolver::class))->get($v->id, collect());

        return [
            'visit' => $v, 'locked' => self::locked($v),
            'date' => \Illuminate\Support\Carbon::parse($v->visit_date), 'time' => $v->created_at?->format('H.i'),
            'poli' => CurrentOutlet::polis()[$v->poli] ?? $v->poli, 'ticket' => $v->queue_code,
            'doctor' => $v->doctor?->name ?? User::find($c?->doctor_id)?->name ?? '—',
            'complaint' => $v->complaint ?: $c?->subjective, 'soap' => ['Subjektif' => $c?->subjective, 'Objektif' => $c?->objective, 'Asesmen' => $c?->assessment, 'Plan' => $c?->plan],
            'triage' => $v->triage_data ?? [],
            'dx_primary' => $primary ? trim($primary['icd10'].' '.($primary['name'] ?? '')) : null,
            'dx_extra' => $dx->reject(fn ($d) => $d === $primary)->map(fn ($d) => trim($d['icd10'].' '.($d['name'] ?? '')))->values(),
            'procedures' => collect($c?->procedures ?? [])->map(fn ($p) => ['name' => $tariffs[$p['tariff_id']]->name ?? '—', 'code' => $tariffs[$p['tariff_id']]->code ?? '', 'qty' => $p['qty'] ?? 1, 'performer' => $p['performer_name'] ?? '']),
            'drugs' => $drugs,
            'results' => $results,
            'referral' => array_filter($c?->referral ?? []) ?: null,
            'referral_row' => \Illuminate\Support\Facades\Schema::hasTable('referrals') ? \App\Models\Referral::where('visit_id', $v->id)->first() : null,
            'addenda' => $c?->addenda ?? [],
            'documents' => PatientDocument::where('visit_id', $v->id)->orderBy('created_at')->get(),
            'flags' => array_values(array_filter([
                ! empty(array_filter($c?->referral ?? [])) ? 'Dirujuk' : null,
                $results->contains('kind', 'Lab') ? 'Ada hasil lab' : null,
                $results->contains('kind', 'Radiologi') ? 'Ada radiologi' : null,
                ! empty($c?->addenda) ? 'Ada addendum' : null,
                $results->contains('corrected', true) ? 'Dikoreksi' : null,
            ])),
        ];
    }

    /** Ringkasan di atas daftar kunjungan (6.2). */
    public static function summary(Patient $patient): array
    {
        $visits = self::query($patient)->get()->filter(fn ($v) => self::locked($v));
        $last = $visits->first();
        $frequent = $visits->filter(fn ($v) => \Illuminate\Support\Carbon::parse($v->visit_date)->gte(now()->subYear()))
            ->flatMap(fn ($v) => collect($v->consultation->diagnoses ?? [])->map(fn ($d) => trim($d['icd10'].' '.($d['name'] ?? ''))))
            ->countBy()->sortDesc()->take(3);
        $results = $visits->isEmpty() ? collect() : ConsultationController::supportResults($visits->pluck('id')->all(), app(ModuleResolver::class), true)->flatten(1)->take(3);

        return ['last' => $last ? self::entry($last) : null, 'frequent' => $frequent, 'results' => $results];
    }

    /** C37: setiap akses riwayat dicatat (user, role, pasien, kunjungan, waktu, alamat halaman). */
    public static function log(string $action, ?Patient $patient, ?Visit $visit = null, array $extra = []): void
    {
        $u = auth()->user();
        DB::table('audit_logs')->insert(['sync_uuid' => (string) \Illuminate\Support\Str::uuid(), 'actor_sync_uuid' => $u?->sync_uuid, 'user_id' => $u?->id,
            'outlet_id' => CurrentOutlet::id(), 'entity' => $visit ? 'visits' : 'patients', 'entity_id' => (string) ($visit?->id ?? $patient?->id), 'action' => $action,
            'changes' => json_encode(['role' => $u?->role, 'patient_id' => $patient?->id, 'patient' => $patient?->name, 'visit_id' => $visit?->id, 'url' => request()->fullUrl()] + $extra, JSON_UNESCAPED_UNICODE),
            'created_at' => now()]);
    }
}
