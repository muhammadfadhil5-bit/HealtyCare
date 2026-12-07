<?php

namespace Database\Seeders;

use App\Models\Outlet;
use App\Models\User;
use App\Models\Patient;
use App\Models\Visit;
use App\Models\Invoice;
use App\Models\Payment;
use App\Core\Billing\BillingService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoClinicDataSeeder extends Seeder
{
    public function run(): void
    {
        $outlet = Outlet::current();
        if (! $outlet) {
            $this->command?->warn('Data demo klinik dilewati: belum ada outlet aktif di server ini.');
            return;
        }

        $services = $outlet->services ?? [];
        if (in_array('rawat_jalan', $services, true)) {
            $outlet->update(['services' => array_values(array_unique([...$services, 'poli_gigi', 'kia']))]);
        }

        $accounts = [
            ['name' => 'dr. Andi Pratama', 'username' => 'dokter_umum', 'email' => 'dokter.umum@demo.test', 'role' => 'doctor', 'contact' => '081200000101'],
            ['name' => 'drg. Siti Lestari', 'username' => 'dokter_gigi', 'email' => 'dokter.gigi@demo.test', 'role' => 'doctor', 'contact' => '081200000102'],
            ['name' => 'dr. Rina Maharani', 'username' => 'dokter_kia', 'email' => 'dokter.kia@demo.test', 'role' => 'doctor', 'contact' => '081200000103'],
            ['name' => 'Rani Puspita', 'username' => 'pendaftaran', 'email' => 'pendaftaran@demo.test', 'role' => 'registration', 'contact' => '081200000104'],
            ['name' => 'Dewi Anggraini', 'username' => 'perawat', 'email' => 'perawat@demo.test', 'role' => 'nurse', 'contact' => '081200000105'],
            ['name' => 'Budi Santoso', 'username' => 'kasir', 'email' => 'kasir@demo.test', 'role' => 'cashier', 'contact' => '081200000106'],
            ['name' => 'Maya Fitriani', 'username' => 'farmasi', 'email' => 'farmasi@demo.test', 'role' => 'pharmacist', 'contact' => '081200000107'],
            ['name' => 'Rudi Hartono', 'username' => 'lab', 'email' => 'lab@demo.test', 'role' => 'lab_analyst', 'contact' => '081200000108'],
            ['name' => 'Lina Kartika', 'username' => 'lab2', 'email' => 'lab2@demo.test', 'role' => 'lab_analyst', 'contact' => '081200000111'],
            ['name' => 'Wulan Sari', 'username' => 'radiologi', 'email' => 'radiologi@demo.test', 'role' => 'radiographer', 'contact' => '081200000109'],
            ['name' => 'Sinta Wulandari', 'username' => 'rawatinap', 'email' => 'rawatinap@demo.test', 'role' => 'ward_nurse', 'contact' => '081200000110'],
            ['name' => 'Dedi Kurniawan', 'username' => 'housekeeping', 'email' => 'housekeeping@demo.test', 'role' => 'housekeeping', 'contact' => '081200000112'],
        ];

        foreach ($accounts as $account) {
            User::updateOrCreate(['email' => $account['email']], $account + [
                'password' => 'password',
                'account_type' => 'OUTLET',
                'outlet_id' => $outlet->id,
                'account_source' => config('erp.mode') === 'cloud' ? 'CLOUD' : 'LOKAL',
                'must_change_password' => false,
                'failed_login_attempts' => 0,
                'is_locked' => false,
                'is_active' => true,
            ]);
        }

        $schedules = [
            ['doctor_name' => 'dr. Andi Pratama', 'poli' => 'umum', 'weekday' => '1', 'start_time' => '08:00', 'end_time' => '12:00', 'quota_online' => 10, 'quota_walkin' => 10],
            ['doctor_name' => 'drg. Siti Lestari', 'poli' => 'gigi', 'weekday' => '2', 'start_time' => '09:00', 'end_time' => '13:00', 'quota_online' => 6, 'quota_walkin' => 8],
            ['doctor_name' => 'dr. Rina Maharani', 'poli' => 'kia', 'weekday' => '3', 'start_time' => '08:00', 'end_time' => '11:00', 'quota_online' => 8, 'quota_walkin' => 8],
        ];

        foreach ($schedules as $schedule) {
            $key = ['outlet_id' => $outlet->id, 'doctor_name' => $schedule['doctor_name'], 'weekday' => $schedule['weekday']];
            $values = $schedule + ['doctor_id' => DB::table('users')->where('role', 'doctor')->where('name', $schedule['doctor_name'])->value('id'), 'is_active' => true, 'updated_at' => now()];
            if (DB::table('e_doctor_schedules')->where($key)->exists()) {
                DB::table('e_doctor_schedules')->where($key)->update($values);
            } else {
                DB::table('e_doctor_schedules')->insert($key + $values + ['id' => (string) Str::uuid(), 'version' => 1, 'created_at' => now()]);
            }
        }

        $this->seedCashierInvoices($outlet);

        $this->command?->info('Data demo outlet '.$outlet->code.' siap: 7 akun dan 3 jadwal dokter. Password semua akun: password');
    }

    private function seedCashierInvoices(Outlet $outlet): void
    {
        $cashier = User::where('email', 'kasir@demo.test')->where('outlet_id', $outlet->id)->first();
        $doctorIds = [
            'umum' => User::where('email', 'dokter.umum@demo.test')->value('id'),
            'gigi' => User::where('email', 'dokter.gigi@demo.test')->value('id'),
            'kia' => User::where('email', 'dokter.kia@demo.test')->value('id'),
        ];
        if (! $cashier) {
            return;
        }

        $rows = [
            ['key' => 'KASIR-DEMO-UNPAID', 'name' => 'Rina Marlina', 'mrn' => 'DEMO-KASIR-001', 'poli' => 'kia', 'doctor' => 'dr. Rina Maharani', 'date' => today()->setTime(9, 10), 'status' => 'open', 'amount' => 90000, 'paid' => null, 'method' => null],
            ['key' => 'KASIR-DEMO-PARTIAL', 'name' => 'Agus Setiawan', 'mrn' => 'DEMO-KASIR-002', 'poli' => 'umum', 'doctor' => 'dr. Andi Pratama', 'date' => today()->setTime(9, 25), 'status' => 'open', 'amount' => 125000, 'paid' => 50000, 'method' => 'tunai'],
            ['key' => 'KASIR-DEMO-PAID', 'name' => 'Dewi Lestari', 'mrn' => 'DEMO-KASIR-003', 'poli' => 'gigi', 'doctor' => 'drg. Siti Lestari', 'date' => today()->setTime(10, 5), 'status' => 'paid', 'amount' => 183700, 'paid' => 183700, 'method' => 'qris'],
            ['key' => 'KASIR-DEMO-VOID', 'name' => 'Budi Santoso', 'mrn' => 'DEMO-KASIR-004', 'poli' => 'umum', 'doctor' => 'dr. Andi Pratama', 'date' => today()->setTime(10, 20), 'status' => 'void', 'amount' => 75000, 'paid' => null, 'method' => null],
        ];

        foreach ($rows as $row) {
            $patient = Patient::firstOrCreate(
                ['outlet_id' => $outlet->id, 'mrn' => $row['mrn']],
                ['name' => $row['name'], 'birth_date' => '1990-05-01', 'sex' => 'P', 'phone' => '081200000'.substr($row['mrn'], -3)]
            );
            $visit = Visit::firstOrCreate(
                ['outlet_id' => $outlet->id, 'registration_data->demo_key' => $row['key']],
                ['patient_id' => $patient->id, 'visit_date' => $row['date']->toDateString(), 'poli' => $row['poli'], 'queue_no' => Visit::where('outlet_id', $outlet->id)->count() + 1, 'doctor_id' => $doctorIds[$row['poli']], 'payer_type' => 'umum', 'status' => 'done', 'registration_data' => ['demo_key' => $row['key']]]
            );

            $invoice = Invoice::firstOrCreate(
                ['visit_id' => $visit->id],
                ['outlet_id' => $outlet->id, 'number' => 'INV-'.$row['key'], 'total' => 0, 'status' => 'open', 'created_at' => $row['date'], 'updated_at' => $row['date']]
            );
            if (! $invoice->items()->exists()) {
                BillingService::addItem($invoice, null, 'Konsultasi '.$row['poli'], 1, $row['amount']);
            }
            if ($row['paid'] && ! $invoice->payments()->exists()) {
                BillingService::addPayment($invoice, $row['method'], $row['paid'], null, $cashier->id);
                $invoice->payments()->where('cashier_id', $cashier->id)->update(['paid_at' => $row['date']]);
            }
            if ($row['status'] === 'void' && $invoice->status !== 'void') {
                $invoice->update(['status' => 'void', 'void_reason' => 'Data demo kasir', 'voided_by' => $cashier->id, 'voided_at' => $row['date'], 'status_history' => [['status' => 'void', 'reason' => 'Data demo kasir', 'actor_id' => $cashier->id, 'actor_name' => $cashier->name, 'created_at' => $row['date']->toIso8601String()]]]);
            }
            $invoice->created_at = $row['date'];
            $invoice->saveQuietly();
        }
    }
}
