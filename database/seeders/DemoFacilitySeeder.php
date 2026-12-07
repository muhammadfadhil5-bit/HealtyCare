<?php

namespace Database\Seeders;

use App\Models\Entity;
use Illuminate\Database\Seeder;

/** Master faskes tujuan rujukan demo (Spec Rujukan PT-7). Jalankan: php artisan db:seed --class=DemoFacilitySeeder */
class DemoFacilitySeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['RSUD-KOTA', 'RSUD Kota', 'rs', '0101R001'], ['RS-HARAPAN', 'RS Harapan Bunda', 'rs', '0101R002'],
            ['RS-MATA', 'RS Mata Cendana', 'rs', '0101R003'], ['KL-SPESIALIS', 'Klinik Utama Medika', 'klinik', '0101U001'],
            ['PKM-TENGAH', 'Puskesmas Kota Tengah', 'puskesmas', '0101P001'],
        ] as [$code, $name, $type, $bpjs]) {
            if (! Entity::for('facilities')->newQuery()->where('code', $code)->exists()) {
                Entity::for('facilities')->newQuery()->create(['code' => $code, 'name' => $name, 'type' => $type, 'bpjs_code' => $bpjs, 'is_active' => true]);
            }
        }
    }
}
