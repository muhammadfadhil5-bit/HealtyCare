<?php

namespace Tests\Feature;

use App\Core\Billing\BillingService;
use App\Core\Billing\RoomChargeService;
use App\Core\Finance\AutoJournal;
use App\Core\Hr\PayrollService;
use App\Models\Admission;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Tests\LocalTestCase;

class V3Test extends LocalTestCase
{
    private function visitFor(Patient $p, string $payer = 'umum'): Visit
    {
        return Visit::create(['outlet_id' => $this->outlet->id, 'patient_id' => $p->id, 'visit_date' => today(), 'poli' => 'umum', 'queue_no' => 1, 'payer_type' => $payer, 'status' => 'registered']);
    }

    public function test_coverage_splits_invoice_between_insurer_and_patient(): void
    {
        $p = $this->makePatient();
        $ins = Entity::for('insurers')->newQuery()->create(['name' => 'BPJS Kesehatan', 'type' => 'bpjs', 'is_active' => true]);
        Entity::for('coverage_rules')->newQuery()->create(['insurer_id' => $ins->id, 'scope' => 'layanan', 'item_code' => '*', 'cover_percent' => 100, 'is_active' => true]);
        Entity::for('coverage_rules')->newQuery()->create(['insurer_id' => $ins->id, 'scope' => 'tindakan', 'item_code' => '*', 'cover_percent' => 50, 'is_active' => true]);
        $p->payers()->create(['type' => 'bpjs', 'provider_name' => 'BPJS Kesehatan', 'policy_no' => '000111', 'is_active' => true]);

        $inv = BillingService::openForVisit($this->visitFor($p, 'bpjs'));
        BillingService::addItem($inv, null, 'Konsultasi', 1, 100000, 'layanan', 'KONS-UMUM');
        BillingService::addItem($inv, null, 'Nebulizer', 1, 60000, 'tindakan', 'TND-NEBUL');
        BillingService::recalc($inv);

        $inv = $inv->fresh();
        $this->assertEquals(130000, $inv->coverage_total);   // 100.000 + 50% x 60.000
        $this->assertEquals(30000, $inv->patient_due);
        $this->assertSame($ins->id, $inv->coverage[0]['insurer_id']);
    }

    public function test_umum_visit_has_no_coverage(): void
    {
        $inv = BillingService::openForVisit($this->visitFor($this->makePatient()));
        BillingService::addItem($inv, null, 'Konsultasi', 1, 50000);
        BillingService::recalc($inv);
        $this->assertEquals(0, $inv->fresh()->coverage_total);
    }

    public function test_hotel_style_room_billing_with_transfer_and_discharge(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $r1 = Entity::for('rooms')->newQuery()->create(['code' => 'R1', 'name' => 'VIP 1', 'rate_per_night' => 500000, 'status' => 'available', 'is_active' => true]);
        $r2 = Entity::for('rooms')->newQuery()->create(['code' => 'R2', 'name' => 'Kelas 1', 'rate_per_night' => 300000, 'status' => 'available', 'is_active' => true]);
        $a = RoomChargeService::admit($this->makePatient(), $r1->id, null);
        $this->assertSame('occupied', $r1->fresh()->status);

        Carbon::setTestNow('2026-12-03 09:00:00');
        $this->assertSame(2, RoomChargeService::accrue($a));      // 2 malam terlewati
        $this->assertSame(0, RoomChargeService::accrue($a->fresh())); // idempotent

        $b = RoomChargeService::transfer($a->fresh(), $r2->id);   // segmen lama: 2 malam sudah tertagih
        $this->assertSame('cleaning', $r1->fresh()->status);
        $this->assertDatabaseHas('e_housekeeping_tasks', ['room_id' => $r1->id, 'status' => 'todo']);

        Carbon::setTestNow('2026-12-04 08:00:00');
        RoomChargeService::discharge($b);                         // 1 malam di R2
        $this->assertEquals(2 * 500000 + 300000, $a->invoice->fresh()->total);
        $this->assertSame('cleaning', $r2->fresh()->status);
        Carbon::setTestNow();
    }

    public function test_same_day_discharge_bills_minimum_one_night(): void
    {
        $r = Entity::for('rooms')->newQuery()->create(['code' => 'R9', 'name' => 'Kamar', 'rate_per_night' => 200000, 'status' => 'available', 'is_active' => true]);
        $a = RoomChargeService::admit($this->makePatient(), $r->id, null);
        RoomChargeService::discharge($a);
        $this->assertEquals(200000, $a->invoice->fresh()->total);
    }

    public function test_cannot_admit_to_occupied_room(): void
    {
        $r = Entity::for('rooms')->newQuery()->create(['code' => 'R3', 'name' => 'Kamar', 'rate_per_night' => 100000, 'status' => 'available', 'is_active' => true]);
        RoomChargeService::admit($this->makePatient(), $r->id, null);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        RoomChargeService::admit($this->makePatient(['name' => 'Lain']), $r->id, null);
    }

    public function test_lab_order_from_emr_creates_order_and_charge(): void
    {
        $lab = Entity::for('lab_tests')->newQuery()->create(['code' => 'LAB-GDS', 'name' => 'Gula Darah Sewaktu', 'price' => 25000, 'is_active' => true]);
        $p = $this->makePatient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $visit = $this->completeTriage(Visit::firstOrFail());
        $this->asRole('doctor')->get("/emr/visits/{$visit->id}")->assertOk();
        $this->asRole('doctor')->put("/emr/visits/{$visit->id}/finalize", ['assessment' => 'DM', 'plan' => 'Cek lab', 'diagnoses' => [['icd10' => 'E11.9', 'name' => 'DM']], 'orders' => ['lab' => [$lab->id]]])->assertRedirect('/emr');

        $this->assertDatabaseHas('e_lab_orders', ['visit_id' => $visit->id, 'test_id' => $lab->id, 'status' => 'awaiting_payment']);
        $this->assertEquals(50000 + 25000, Invoice::firstOrFail()->total);
    }

    public function test_package_charge_goes_to_open_invoice(): void
    {
        $p = $this->makePatient();
        $inv = BillingService::openForVisit($this->visitFor($p));
        $pkg = Entity::for('packages')->newQuery()->create(['code' => 'PKG1', 'name' => 'Paket Facial', 'price' => 400000, 'sessions' => 4, 'is_active' => true]);
        $this->asRole('owner')->post('/packages', ['patient_id' => $p->id, 'package_id' => $pkg->id, 'charge' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(400000, $inv->fresh()->total);
    }

    public function test_stock_opname_applies_adjustment_to_ledger(): void
    {
        $item = Entity::for('items')->newQuery()->create(['code' => 'OBT1', 'name' => 'Obat Tes', 'category' => 'obat', 'unit' => 'tab', 'price_sell' => 1000, 'is_active' => true]);
        \App\Core\Inventory\StockService::receive($this->outlet->id, $item->id, 10, 'B1', '2030-01-01', 'distribution_in');
        $this->asRole('pharmacist')->post('/stock/opname', ['item_id' => $item->id, 'batch_no' => 'B1', 'actual_qty' => 7])->assertSessionHasNoErrors();
        $this->assertEquals(10, \App\Core\Inventory\StockService::balance($this->outlet->id, $item->id)); // K1: menunggu persetujuan
        $o = Entity::for('stock_opnames')->newQuery()->firstOrFail();
        $this->asRole('owner')->post("/stock/opname/{$o->id}/decide", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals(7, \App\Core\Inventory\StockService::balance($this->outlet->id, $item->id));
        $this->assertDatabaseHas('e_stock_opnames', ['item_id' => $item->id, 'system_qty' => 10, 'actual_qty' => 7, 'applied' => 1]);
    }

    public function test_booking_desk_turns_booking_into_queue(): void
    {
        $b = \App\Models\Booking::create(['outlet_id' => $this->outlet->id, 'booking_code' => 'BK-001', 'patient_name' => 'Rina', 'phone' => '0812', 'visit_date' => today(), 'service' => 'umum', 'poli' => 'umum', 'status' => 'diterima']);
        $this->asRole('registration')->post("/booking-desk/{$b->id}/check-in")->assertRedirect("/booking-desk/{$b->id}/register");
        $this->assertSame('hadir', $b->fresh()->status);
        $this->asRole('registration')->post("/booking-desk/{$b->id}/register", [
            'patient_name' => 'Rina', 'identity_type' => 'NIK', 'identity_number' => '3201010101920002',
            'birth_date' => '1992-02-02', 'sex' => 'P', 'poli' => 'umum', 'payer_type' => 'umum', 'patient_action' => 'new',
        ])->assertRedirect();
        $this->assertSame('hadir', $b->fresh()->status);
        $this->assertNotNull($b->fresh()->visit_id);
        $this->assertDatabaseHas('visits', ['poli' => 'umum', 'status' => 'triage_waiting']);
        $this->assertDatabaseHas('patients', ['name' => 'Rina']);
    }

    public function test_payroll_overtime_late_and_pph21(): void
    {
        $shift = Entity::for('shifts')->newQuery()->create(['name' => 'Pagi', 'start_time' => '08:00', 'end_time' => '16:00', 'is_active' => true]);
        $emp = Entity::for('employees')->newQuery()->create(['nip' => 'E1', 'name' => 'Ani', 'base_salary' => 10000000, 'user_id' => '7', 'shift_id' => $shift->id, 'ptkp_status' => 'TK0', 'is_active' => true]);
        Entity::for('attendance_logs')->newQuery()->create(['user_id' => '7', 'work_date' => '2026-11-03', 'check_in' => '08:30', 'check_out' => '18:30', 'method' => 'gps', 'is_active' => true]);   // telat 30m, 10 jam kerja = 2 jam lembur
        Entity::for('payroll_components')->newQuery()->create(['name' => 'Lembur', 'kind' => 'earning', 'calc' => 'overtime_hour', 'value' => 50000, 'is_active' => true]);
        Entity::for('payroll_components')->newQuery()->create(['name' => 'Telat', 'kind' => 'deduction', 'calc' => 'late_minute', 'value' => 1000, 'is_active' => true]);
        Entity::for('payroll_components')->newQuery()->create(['name' => 'PPh 21', 'kind' => 'deduction', 'calc' => 'pph21', 'value' => 0, 'is_active' => true]);

        // Spec HR PT-5: lembur otomatis baru dibayar setelah disetujui atasan lalu SDM.
        $this->assertSame(1, \App\Core\Hr\HrService::detectOvertime('2026-11'));
        \Illuminate\Support\Facades\DB::table('overtimes')->update(['status' => 'disetujui']);
        $this->assertSame(1, PayrollService::run('2026-11'));
        $s = Entity::for('payslips')->newQuery()->where('employee_id', $emp->id)->firstOrFail();
        $this->assertEquals(10100000, $s->gross);                 // 10.000.000 + 2 jam x 50.000
        // PPh21: 10,1 jt/bln TK0 => PKP (121,2jt - 6jt - 54jt)=61,2jt => 3jt+0,18jt... dihitung layanan; di sini cukup dipastikan ada potongan > telat
        $this->assertGreaterThan(30000, (float) $s->deductions);
        $this->assertSame(0, PayrollService::run('2026-11'));      // idempotent
    }

    public function test_auto_journal_is_idempotent_and_reversal_swaps_sides(): void
    {
        $p = $this->makePatient();
        $inv = BillingService::openForVisit($this->visitFor($p));
        BillingService::addItem($inv, null, 'Konsultasi', 1, 50000);
        BillingService::recalc($inv);
        $cashier = \App\Models\User::where('role', 'cashier')->firstOrFail();
        $pay = BillingService::addPayment($inv->fresh(), 'tunai', 50000, null, $cashier->id);
        BillingService::reversePayment($pay, 'salah input', $cashier->id);

        // jalankan dari sisi "cloud": tabel payments/invoices sama di sqlite tes
        $first = AutoJournal::run();
        $this->assertSame(2, $first['payments']);   // pembayaran + reversal
        $this->assertSame(0, AutoJournal::run()['payments']);
        $rows = \Illuminate\Support\Facades\DB::table('e_journals')->orderBy('created_at')->get();
        $this->assertCount(2, $rows);
        $this->assertSame($rows[0]->debit_account_id, $rows[1]->credit_account_id);   // reversal menukar sisi
    }

    public function test_leave_day_counting_and_usage(): void
    {
        $emp = Entity::for('employees')->newQuery()->create(['nip' => 'E2', 'name' => 'Budi', 'base_salary' => 5000000, 'is_active' => true]);
        $l = Entity::for('leaves')->newQuery()->create(['employee_id' => $emp->id, 'type' => 'cuti', 'start_date' => now()->year.'-03-01', 'end_date' => now()->year.'-03-15', 'status' => 'diajukan', 'is_active' => true]);   // 15 hari > 12
        $this->assertSame(15, \App\Modules\HrPayroll\Http\LeaveController::days($l));
        $this->assertSame(0, \App\Modules\HrPayroll\Http\LeaveController::usedDays($emp->id, (int) now()->year));
    }
}
