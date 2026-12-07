<?php

namespace Database\Seeders;

use App\Models\Entity;
use App\Models\Outlet;
use Illuminate\Database\Seeder;

/** Aktifkan layanan Laboratorium & Radiologi di outlet dan isi master pemeriksaan contoh (idempoten). */
class LabRadiologySeeder extends Seeder
{
    // [kode, nama, satuan, rujukan, harga, sampel, numerik, ref_low, ref_high, crit_low, crit_high]
    public const LAB = [
        ['LAB-DL', 'Darah Lengkap', '-', 'Hb 12–16 g/dL; Leukosit 4.000–10.000/µL', 75000, 'Darah EDTA', false, null, null, null, null],
        ['LAB-GDS', 'Gula Darah Sewaktu', 'mg/dL', '70–199', 25000, 'Darah', true, 70, 199, 50, 400],
        ['LAB-GDP', 'Gula Darah Puasa', 'mg/dL', '70–100', 25000, 'Darah', true, 70, 100, 50, 400],
        ['LAB-CHOL', 'Kolesterol Total', 'mg/dL', '< 200', 35000, 'Darah', true, null, 199, null, null],
        ['LAB-UA', 'Asam Urat', 'mg/dL', '2,4–7,0', 30000, 'Darah', true, 2.4, 7.0, null, null],
        ['LAB-K', 'Kalium', 'mmol/L', '3,5–5,0', 45000, 'Darah', true, 3.5, 5.0, 2.5, 6.0],
        ['LAB-URIN', 'Urinalisis', '-', 'Normal', 40000, 'Urin', false, null, null, null, null],
        ['LAB-WIDAL', 'Tes Widal', '-', 'Negatif / < 1/160', 60000, 'Darah', false, null, null, null, null],
        ['LAB-NS1', 'Dengue NS1', '-', 'Negatif', 150000, 'Darah', false, null, null, null, null],
        ['LAB-HCG', 'Tes Kehamilan (HCG)', '-', 'Negatif', 30000, 'Urin', false, null, null, null, null],
    ];

    public const RAD = [
        ['RAD-THX', 'Rontgen Thorax PA', 150000],
        ['RAD-DENT', 'Rontgen Gigi Panoramik', 175000],
        ['RAD-USGA', 'USG Abdomen', 250000],
        ['RAD-USGO', 'USG Kehamilan (Obstetri)', 200000],
    ];

    public function run(): void
    {
        foreach (Outlet::all() as $o) {
            $o->update(['services' => array_values(array_unique(array_merge($o->services ?? [], ['laboratorium', 'radiologi'])))]);
            foreach (self::LAB as [$code, $name, $unit, $ref, $price, $sample, $num, $lo, $hi, $clo, $chi]) {
                Entity::for('lab_tests')->newQuery()->updateOrCreate(['outlet_id' => $o->id, 'code' => $code], ['name' => $name, 'unit' => $unit, 'ref_range' => $ref, 'price' => $price, 'sample_type' => $sample, 'numeric' => $num, 'ref_low' => $lo, 'ref_high' => $hi, 'crit_low' => $clo, 'crit_high' => $chi, 'is_active' => true]
                    + ($code === 'LAB-DL' ? ['components' => json_encode(\App\Core\Lab\SupportOrders::CBC), 'numeric' => true, 'unit' => null, 'ref_range' => 'Lihat per parameter'] : []));
            }
            foreach (self::RAD as [$code, $name, $price]) {
                Entity::for('rad_exams')->newQuery()->updateOrCreate(['outlet_id' => $o->id, 'code' => $code], ['name' => $name, 'price' => $price, 'is_active' => true]);
            }
        }
    }
}
