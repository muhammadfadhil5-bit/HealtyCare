<?php

namespace App\Modules\Satusehat\Services;

/**
 * Pembentuk FHIR Bundle dari payload kunjungan: Encounter, Condition (ICD-10), Procedure (teks), Observation tanda vital (LOINC).
 * BELUM diuji ke SATUSEHAT. Perlu divalidasi terhadap profil/ValueSet resmi saat sandbox tersedia
 * (kode LOINC & satuan UCUM di bawah mengikuti umumnya; Procedure belum dipetakan ke SNOMED/ICD-9-CM; MedicationRequest belum ada).
 */
class EncounterBundleBuilder
{
    public static function build(array $p, string $orgIhsId, ?string $locationId = null): array
    {
        $encId = $p['id'] ?? throw new \InvalidArgumentException('payload.id wajib');
        $patientIhs = $p['patient_ihs'] ?? throw new \InvalidArgumentException('payload.patient_ihs wajib (cari via NIK di MPI)');
        $practitionerIhs = $p['practitioner_ihs'] ?? throw new \InvalidArgumentException('payload.practitioner_ihs wajib');

        $encounterUuid = 'urn:uuid:'.$encId;

        $entries = [[
            'fullUrl' => $encounterUuid,
            'resource' => [
                'resourceType' => 'Encounter',
                'identifier' => [['system' => "http://sys-ids.kemkes.go.id/encounter/{$orgIhsId}", 'value' => $encId]],
                'status' => 'finished',
                'class' => ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => $p['class'] ?? 'AMB', 'display' => 'ambulatory'],
                'subject' => ['reference' => "Patient/{$patientIhs}"],
                'participant' => [['individual' => ['reference' => "Practitioner/{$practitionerIhs}"]]],
                'serviceProvider' => ['reference' => "Organization/{$orgIhsId}"],
                'location' => $locationId ? [['location' => ['reference' => "Location/{$locationId}"]]] : [],
            ],
            'request' => ['method' => 'POST', 'url' => 'Encounter'],
        ]];

        foreach ($p['diagnoses'] ?? [] as $d) {
            $entries[] = [
                'fullUrl' => 'urn:uuid:'.($d['id'] ?? uniqid()),
                'resource' => [
                    'resourceType' => 'Condition',
                    'clinicalStatus' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical', 'code' => 'active']]],
                    'code' => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => $d['icd10'], 'display' => $d['name'] ?? $d['icd10']]]],
                    'subject' => ['reference' => "Patient/{$patientIhs}"],
                    'encounter' => ['reference' => $encounterUuid],
                ],
                'request' => ['method' => 'POST', 'url' => 'Condition'],
            ];
        }

        foreach ($p['procedures'] ?? [] as $pr) {
            $entries[] = [
                'fullUrl' => 'urn:uuid:'.($pr['id'] ?? uniqid()),
                'resource' => [
                    'resourceType' => 'Procedure', 'status' => 'completed',
                    'code' => ['text' => $pr['name']],
                    'subject' => ['reference' => "Patient/{$patientIhs}"],
                    'encounter' => ['reference' => $encounterUuid],
                ],
                'request' => ['method' => 'POST', 'url' => 'Procedure'],
            ];
        }

        foreach (self::vitalObservations($p['vitals'] ?? []) as $o) {
            $entries[] = [
                'fullUrl' => 'urn:uuid:'.uniqid('obs-'),
                'resource' => [
                    'resourceType' => 'Observation', 'status' => 'final',
                    'category' => [['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'vital-signs']]]],
                    'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => $o['loinc'], 'display' => $o['display']]]],
                    'subject' => ['reference' => "Patient/{$patientIhs}"],
                    'encounter' => ['reference' => $encounterUuid],
                    'valueQuantity' => ['value' => $o['value'], 'unit' => $o['unit'], 'system' => 'http://unitsofmeasure.org', 'code' => $o['ucum']],
                ],
                'request' => ['method' => 'POST', 'url' => 'Observation'],
            ];
        }

        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => $entries];
    }

    /** Kunci vitals RME: td ("120/80"), nadi, suhu, rr, bb, tb. Nilai tak numerik dilewati. */
    public static function vitalObservations(array $v): array
    {
        $out = [];
        $num = fn ($x) => is_numeric(str_replace(',', '.', (string) $x)) ? (float) str_replace(',', '.', (string) $x) : null;
        if (! empty($v['td']) && preg_match('/^(\d{2,3})\s*\/\s*(\d{2,3})$/', trim($v['td']), $m)) {
            $out[] = ['loinc' => '8480-6', 'display' => 'Systolic blood pressure', 'value' => (float) $m[1], 'unit' => 'mmHg', 'ucum' => 'mm[Hg]'];
            $out[] = ['loinc' => '8462-7', 'display' => 'Diastolic blood pressure', 'value' => (float) $m[2], 'unit' => 'mmHg', 'ucum' => 'mm[Hg]'];
        }
        foreach ([['nadi', '8867-4', 'Heart rate', '/min', '/min'], ['suhu', '8310-5', 'Body temperature', 'C', 'Cel'], ['rr', '9279-1', 'Respiratory rate', '/min', '/min'], ['bb', '29463-7', 'Body weight', 'kg', 'kg'], ['tb', '8302-2', 'Body height', 'cm', 'cm']] as [$k, $loinc, $disp, $unit, $ucum]) {
            if (($val = $num($v[$k] ?? null)) !== null) {
                $out[] = ['loinc' => $loinc, 'display' => $disp, 'value' => $val, 'unit' => $unit, 'ucum' => $ucum];
            }
        }

        return $out;
    }
}
