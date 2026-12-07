<?php

namespace App\Modules\Emr\Services;

use App\Models\Consultation;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/** Menaruh kunjungan selesai di sync_outbox. Cloud lalu membuat antrian SATUSEHAT (lokal -> cloud -> SATUSEHAT). */
class EncounterPublisher
{
    public static function publish(Visit $visit, Consultation $c): void
    {
        if (config('erp.mode') !== 'local') {
            return;
        }
        $visit->loadMissing('patient');
        $doctor = \App\Models\User::find($c->doctor_id);

        DB::table('sync_outbox')->insert([
            'entity' => 'encounters',
            'entity_id' => $visit->id,
            'version' => max(1, (int) $c->version),
            'payload' => json_encode([
                'id' => $visit->id,
                'status' => 'finished',
                'class' => $visit->poli === 'igd' ? 'EMER' : 'AMB',
                'patient_ihs' => $visit->patient->ihs_number,
                'patient_nik' => $visit->patient->nik,
                'practitioner_nik' => $doctor?->nik,
                'vitals' => $c->vitals ?? [],
                'procedures' => collect($c->procedures ?? [])->map(fn ($p) => ['id' => $p['tariff_id'] ?? null, 'name' => \App\Models\Tariff::find($p['tariff_id'] ?? null)?->name])->filter(fn ($p) => $p['name'])->values()->all(),
                'practitioner_ihs' => $doctor?->ihs_number,
                'visit_date' => $visit->visit_date->toDateString(),
                'diagnoses' => collect($c->diagnoses ?? [])->map(fn ($d) => ['icd10' => $d['icd10'], 'name' => $d['name'] ?? $d['icd10']])->values()->all(),
            ], JSON_UNESCAPED_UNICODE),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
