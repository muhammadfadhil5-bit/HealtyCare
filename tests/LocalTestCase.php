<?php

namespace Tests;

use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/** Dasar tes untuk server lokal. Mode & modul harus diset sebelum aplikasi boot (rute dimuat per modul). */
abstract class LocalTestCase extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        foreach (['ERP_MODE' => 'local', 'ERP_LOCAL_MODULES' => 'Registration,Emr,Billing,Pharmacy,Inventory,PosApotek,Dental,PackageSales,DoctorFees,Inpatient,BookingDesk,Laboratory,Radiology,Emergency,Housekeeping'] as $k => $v) {
            putenv("$k=$v");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        foreach (['ERP_MODE' => 'cloud', 'ERP_LOCAL_MODULES' => null] as $k => $v) {
            if ($v === null) {
                putenv($k);
                unset($_ENV[$k], $_SERVER[$k]);
            } else {
                putenv("$k=$v");
                $_ENV[$k] = $_SERVER[$k] = $v;
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $this->outlet = Outlet::create([
            'code' => 'KP-01', 'name' => 'Klinik Tes', 'classification' => 'pratama',
            'services' => ['rawat_jalan', 'farmasi'], 'status' => 'active', 'activated_at' => now(),
        ]);
    }

    protected Outlet $outlet;

    protected function asRole(string $role): static
    {
        return $this->actingAs(User::where('role', $role)->firstOrFail());
    }

    /** Jalankan alur perawat (Panggil → Mulai Periksa → Selesai Triase) supaya kunjungan siap diperiksa dokter. */
    protected function completeTriage(\App\Models\Visit $visit): \App\Models\Visit
    {
        $entry = \App\Models\QueueEntry::where('visit_id', $visit->id)->where('stage', 'triage')->firstOrFail();
        $this->asRole('nurse')->post("/triage/{$entry->id}/call", ['room' => config('erp.triage_rooms')[0]])->assertRedirect();
        $this->asRole('nurse')->post("/triage/{$entry->id}/start")->assertRedirect("/triage/{$entry->id}");
        $this->asRole('nurse')->post("/triage/{$entry->id}/finish", ['complaint' => 'Keluhan', 'td' => '120/80', 'nadi' => 80])->assertRedirect('/triage');

        return $visit->fresh();
    }

    /** Jadwal praktik (C30) untuk dokter di poli tertentu; default hari ini. */
    protected function scheduleDoctor(\App\Models\User $doctor, string $poli, ?int $weekday = null): void
    {
        \App\Models\Entity::for('doctor_schedules')->newQuery()->create([
            'outlet_id' => $this->outlet->id, 'doctor_id' => $doctor->id, 'doctor_name' => $doctor->name, 'poli' => $poli,
            'weekday' => (string) ($weekday ?? today()->dayOfWeekIso), 'start_time' => '08:00', 'end_time' => '12:00', 'quota_online' => 5, 'is_active' => true,
        ]);
    }

    /** Kasir membuka shift lalu membayar tagihan lewat Terima Pembayaran (Spec Kasir). */
    protected function payInvoice(\App\Models\Invoice $invoice, array $rows, string $role = 'cashier')
    {
        $u = User::where('role', $role)->firstOrFail();
        if (! \App\Models\CashierShift::openFor($u->id)) {
            $this->actingAs($u)->post('/billing/shift/open', ['opening_cash' => 500000]);
        }

        return $this->actingAs($u)->post("/billing/invoices/{$invoice->id}/accept", ['rows' => $rows]);
    }

    protected function makePatient(array $over = []): \App\Models\Patient
    {
        return \App\Models\Patient::create($over + [
            'outlet_id' => $this->outlet->id, 'mrn' => 'KP-01-'.uniqid(), 'name' => 'Budi Santoso',
            'birth_date' => '1990-05-01', 'sex' => 'L',
        ]);
    }
}
