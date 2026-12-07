<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Outlet;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['owner', 'it', 'finance', 'marketing', 'hr', 'purchasing', 'warehouse', 'ga', 'operations', 'registration', 'doctor', 'nurse', 'ward_nurse', 'cashier', 'pharmacist'] as $role) {
            User::updateOrCreate(['email' => "{$role}@demo.test"], [
                'name' => ucfirst($role).' Demo',
                'password' => 'password',
                'role' => $role,
                'ihs_number' => $role === 'doctor' ? 'N10000001' : null,
            ]);
        }

        // Spec HR C24: isi awal departemen sesuai katalog.
        foreach (['Finance', 'SDM', 'Purchasing', 'GA', 'Marketing', 'IT', 'Operasional'] as $dept) {
            if (! \Illuminate\Support\Facades\DB::table('e_departments')->where('name', $dept)->exists()) {
                \App\Models\Entity::for('departments')->newQuery()->create(['name' => $dept, 'is_active' => true]);
            }
        }

        // Tarif awal (nanti dikelola manajemen di cloud)
        foreach ([
            ['KONS-UMUM', 'Konsultasi Dokter Umum', 'konsultasi', 50000], ['KONS-GIGI', 'Konsultasi Dokter Gigi', 'konsultasi', 75000],
            ['KONS-KIA', 'Konsultasi KIA', 'konsultasi', 60000], ['KONS-KECANTIKAN', 'Konsultasi Kecantikan', 'konsultasi', 100000],
            ['KONS-IGD', 'Layanan IGD', 'konsultasi', 150000], ['ADM-RUJUK', 'Administrasi surat rujukan', 'lainnya', 15000], ['RACIK', 'Biaya racik', 'lainnya', 5000],
            ['TND-JAHIT', 'Hecting luka (per jahitan)', 'tindakan', 35000], ['TND-INFUS', 'Pemasangan infus', 'tindakan', 80000],
            ['TND-NEBUL', 'Nebulizer', 'tindakan', 60000],
            ['KEP-BALUT', 'Ganti balutan', 'keperawatan', 40000], ['KEP-KATETER', 'Pemasangan kateter urin', 'keperawatan', 75000], ['KEP-SUCTION', 'Suction', 'keperawatan', 35000],
            ['LYN-MAKAN', 'Makan penunggu', 'layanan_tambahan', 35000], ['LYN-LAUNDRY', 'Laundry', 'layanan_tambahan', 25000], ['LYN-EXTRABED', 'Ekstra bed', 'layanan_tambahan', 100000], ['TND-EKG', 'EKG', 'tindakan', 90000],
        ] as [$code, $name, $cat, $price]) {
            Tariff::firstOrCreate(['code' => $code], ['name' => $name, 'category' => $cat, 'price' => $price]);
        }

        // Data demo hanya di cloud
        if (config('erp.mode') === 'cloud') {
            $org = Organization::firstOrCreate(['code' => 'HOLD'], ['name' => 'Holding Kesehatan Demo']);
            Outlet::firstOrCreate(['code' => 'KP-001'], [
                'organization_id' => $org->id,
                'name' => 'Klinik Pratama Sehat Sentosa',
                'classification' => 'pratama',
                'services' => config('erp.presets.pratama_rj.services'),
                'payers' => ['umum', 'bpjs'],
                'city' => 'Bandung',
                'status' => 'active',
                'activated_at' => now(),
            ]);
        }

        if (Outlet::current()) {
            $this->call(DemoClinicDataSeeder::class);
        } else {
            $this->command?->warn('Akun dan jadwal demo outlet belum dibuat karena server lokal belum memiliki outlet aktif.');
        }
    }
}
