<?php

namespace Tests\Feature;

use App\Core\Billing\DoctorFeeService;
use App\Core\Hr\HrService;
use App\Core\Hr\PayrollService;
use App\Core\Hr\Pph21;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spec HR / SDM, skenario uji §13. */
class HrSpecTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        config(['erp.mode' => 'cloud']);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function staff(string $name, string $role = 'nurse', array $emp = []): array
    {
        $u = User::create(['name' => $name, 'email' => Str::slug($name).'@demo.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
        $e = Entity::for('employees')->newQuery()->create($emp + ['nip' => 'N'.$u->id, 'name' => $name, 'base_salary' => 5_000_000, 'user_id' => (string) $u->id, 'status' => 'aktif', 'is_active' => true]);

        return [$u, $e];
    }

    private function dept(User $head): string
    {
        return Entity::for('departments')->newQuery()->create(['name' => 'Dept '.$head->id, 'head_user_id' => (string) $head->id, 'is_active' => true])->id;
    }

    public function test_1_attendance_outside_radius_rejected(): void
    {
        $o = Outlet::firstOrFail();
        $o->update(['latitude' => -6.2, 'longitude' => 106.8, 'geofence_m' => 100]);
        $req = \Illuminate\Http\Request::create('/', 'POST', ['latitude' => -6.2 + 250 / 111_320, 'longitude' => 106.8]);
        try {
            (new \App\Core\Attendance\GpsMethod)->verify($req, $o);
            $this->fail('Harus ditolak');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame('Di luar area kerja (250 m dari outlet, batas 100 m).', $e->getMessage());
        }
    }

    public function test_3_4_leave_two_stage_and_quota(): void
    {
        $head = $this->staff('Kepala', 'nurse')[0];
        [$u, $e] = $this->staff('Perawat Satu', 'nurse', ['department_id' => $this->dept($head)]);
        $y = now()->year;
        $this->actingAs($u)->post('/saya/cuti', ['type' => 'cuti', 'start_date' => "$y-03-02", 'end_date' => "$y-03-04"])->assertSessionHasNoErrors();
        $l = Entity::for('leaves')->newQuery()->where('employee_id', $e->id)->firstOrFail();
        $this->assertSame('diajukan', $l->status);
        // HR belum boleh memutuskan sebelum atasan
        $this->actingAs($this->user('hr'))->post(route('payroll.leaves.decide', $l->id), ['decision' => 'disetujui'])->assertForbidden();
        $this->actingAs($head)->post(route('payroll.leaves.decide', $l->id), ['decision' => 'disetujui']);
        $this->assertSame('menunggu_hr', $l->fresh()->status);
        $this->actingAs($this->user('hr'))->post(route('payroll.leaves.decide', $l->id), ['decision' => 'disetujui']);
        $this->assertSame('disetujui', $l->fresh()->status);
        $this->assertSame(9, HrService::leaveQuota($y) - \App\Modules\HrPayroll\Http\LeaveController::usedDays($e->id, $y));

        // 4: ditolak atasan → selesai, jatah tetap
        $this->actingAs($u)->post('/saya/cuti', ['type' => 'cuti', 'start_date' => "$y-05-04", 'end_date' => "$y-05-05"]);
        $l2 = Entity::for('leaves')->newQuery()->where('employee_id', $e->id)->where('status', 'diajukan')->firstOrFail();
        $this->actingAs($head)->post(route('payroll.leaves.decide', $l2->id), ['decision' => 'ditolak']);
        $this->assertSame('ditolak', $l2->fresh()->status);
        $this->assertSame(3, \App\Modules\HrPayroll\Http\LeaveController::usedDays($e->id, $y));
    }

    public function test_5_leave_over_quota_rejected_by_hr(): void
    {
        [, $e] = $this->staff('Perawat Dua');
        $y = now()->year;
        Entity::for('leaves')->newQuery()->create(['employee_id' => $e->id, 'type' => 'cuti', 'start_date' => "$y-01-05", 'end_date' => "$y-01-14", 'status' => 'disetujui', 'is_active' => true]); // 10 hari
        $l = Entity::for('leaves')->newQuery()->create(['employee_id' => $e->id, 'type' => 'cuti', 'start_date' => "$y-02-02", 'end_date' => "$y-02-04", 'status' => 'menunggu_hr', 'is_active' => true]);
        $this->actingAs($this->user('hr'))->post(route('payroll.leaves.decide', $l->id), ['decision' => 'disetujui'])
            ->assertSessionHasErrors(['leave' => "Sisa jatah cuti $y tinggal 2 hari; pengajuan 3 hari."]);
        $this->assertSame('menunggu_hr', $l->fresh()->status);
    }

    public function test_6_7_8_payroll_full_flow_with_journal(): void
    {
        foreach (range(1, 5) as $i) {
            $this->staff("Pegawai $i");
        }
        $p = now()->format('Y-m');
        $hr = $this->user('hr');
        $fin = $this->user('finance');
        $this->actingAs($hr)->post('/payroll/run', ['period' => $p])->assertRedirect();
        $this->assertSame(5, DB::table('e_payslips')->where('period', $p)->where('status', 'draf')->count());
        // 7: bayar sebelum disetujui → ditolak
        $this->actingAs($fin)->post('/payroll/pay', ['period' => $p, 'paid_at' => today()->toDateString()])->assertSessionHasErrors(['period' => 'Gaji periode ini belum disetujui Finance.']);
        $this->actingAs($hr)->post('/payroll/submit', ['period' => $p]);
        $this->actingAs($fin)->post('/payroll/decide', ['period' => $p, 'decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($fin)->post('/payroll/pay', ['period' => $p, 'paid_at' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(5, DB::table('e_payslips')->where('period', $p)->where('status', 'dibayar')->count());
        $nos = DB::table('e_journals')->where('journal_no', 'like', "PAY-$p-%")->pluck('journal_no');
        $this->assertGreaterThanOrEqual(5, $nos->count());
        $this->assertSame($nos->count(), $nos->unique()->count());
        // 8: slip dibayar tidak berubah saat dihitung ulang
        $before = DB::table('e_payslips')->where('period', $p)->orderBy('id')->get(['id', 'net', 'status'])->toArray();
        $this->actingAs($hr)->post('/payroll/run', ['period' => $p, 'recalc' => 1]);
        $this->assertEquals($before, DB::table('e_payslips')->where('period', $p)->orderBy('id')->get(['id', 'net', 'status'])->toArray());
    }

    public function test_9_pph21_ter_category_a(): void
    {
        $this->assertSame(1.5, Pph21::terRate(8_000_000, 'TK0'));
        $this->assertSame(120000.0, Pph21::ter(8_000_000, 'TK0'));
        $this->assertSame('B', Pph21::CATEGORY['K1']);
        Entity::for('payroll_components')->newQuery()->create(['name' => 'PPh 21', 'kind' => 'deduction', 'calc' => 'pph21', 'value' => 0, 'is_active' => true]);
        $this->staff('Ber TER', 'nurse', ['base_salary' => 8_000_000, 'ptkp_status' => 'TK0']);
        PayrollService::run('2026-06');
        $this->assertEquals(120000, DB::table('e_payslips')->where('period', '2026-06')->value('pph21'));
    }

    public function test_10_11_fee_cancelled_or_corrected_on_void(): void
    {
        $inv = new \App\Models\Invoice(['number' => 'INV-FEE-1']);
        $fee = Entity::for('doctor_fees')->newQuery()->create(['doctor_id' => '1', 'doctor_name' => 'dr', 'invoice_number' => 'INV-FEE-1', 'item_description' => 'Tindakan', 'amount' => 50000, 'status' => 'unpaid', 'is_active' => true]);
        DoctorFeeService::cancelForInvoice($inv);
        $this->assertSame('batal', $fee->fresh()->status);
        $this->assertSame(0, DB::table('e_doctor_fees')->where('status', 'unpaid')->count());

        $paid = Entity::for('doctor_fees')->newQuery()->create(['doctor_id' => '1', 'doctor_name' => 'dr', 'invoice_number' => 'INV-FEE-2', 'item_description' => 'Tindakan', 'amount' => 50000, 'status' => 'paid', 'is_active' => true]);
        DoctorFeeService::cancelForInvoice(new \App\Models\Invoice(['number' => 'INV-FEE-2']));
        $this->assertEquals(-50000, DB::table('e_doctor_fees')->where('invoice_number', 'INV-FEE-2')->where('status', 'unpaid')->value('amount'));
        $this->assertSame('paid', $paid->fresh()->status);
    }

    public function test_12_license_reminder_and_dashboard(): void
    {
        $doc = $this->user('doctor');
        $l = Entity::for('licenses')->newQuery()->create(['kind' => 'sip', 'number' => 'SIP-123', 'user_id' => (string) $doc->id, 'expires_on' => today()->addDays(25)->toDateString(), 'is_active' => true]);
        $this->actingAs($this->user('hr'))->get('/dashboard')->assertOk()->assertSee('SIP SIP-123');
        $this->assertDatabaseHas('license_reminders', ['license_id' => $l->id, 'days' => 30]);
    }

    public function test_13_14_access_to_emr_and_salary(): void
    {
        $this->actingAs($this->user('hr'))->get('/emr')->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->user('hr')->id]);
        foreach (['marketing', 'it', 'operations'] as $role) {
            $this->actingAs($this->user($role))->get('/payroll/gaji')->assertForbidden();
            $this->actingAs($this->user($role))->get('/e/payslips')->assertForbidden();
        }
        $this->actingAs($this->user('hr'))->get('/payroll/gaji')->assertOk();
        $this->actingAs($this->user('finance'))->get('/finance')->assertOk()->assertSee(route('payroll.finance'));
        $this->actingAs($this->user('finance'))->get('/payroll/finance')->assertOk();
    }

    public function test_15_own_slip_only(): void
    {
        [$a, $ea] = $this->staff('Perawat A');
        [, $eb] = $this->staff('Perawat B');
        $sa = Entity::for('payslips')->newQuery()->create(['period' => '2026-01', 'employee_id' => $ea->id, 'gross' => 1, 'deductions' => 0, 'net' => 1, 'status' => 'dibayar', 'is_active' => true]);
        $sb = Entity::for('payslips')->newQuery()->create(['period' => '2026-01', 'employee_id' => $eb->id, 'gross' => 1, 'deductions' => 0, 'net' => 1, 'status' => 'dibayar', 'is_active' => true]);
        $this->actingAs($a)->get('/saya')->assertOk()->assertSee(route('self.slip', $sa->id))->assertDontSee(route('self.slip', $sb->id));
        $this->actingAs($a)->get(route('self.slip', $sa->id))->assertOk();
        $this->actingAs($a)->get(route('self.slip', $sb->id))->assertForbidden();
    }

    public function test_16_exited_employee_cannot_login(): void
    {
        [$u, $e] = $this->staff('Keluar Satu', 'marketing');
        $u->update(['account_type' => 'MANAJEMEN']);
        $this->actingAs($this->user('hr'))->post('/payroll/keluar', ['employee_id' => $e->id, 'exit_date' => today()->toDateString(), 'exit_reason' => 'Resign'])->assertSessionHasNoErrors();
        $this->assertFalse($u->fresh()->is_active);
        $this->post('/logout');
        $this->post('/login', ['email' => $u->email, 'password' => 'password'])->assertSessionHasErrors(['email' => 'Akun Anda sudah tidak aktif.']);
        $this->assertDatabaseHas('e_employees', ['id' => $e->id, 'status' => 'keluar']);
    }

    public function test_17_bpjs_rule_by_period(): void
    {
        $hr = $this->user('hr');
        $fin = $this->user('finance');
        foreach ([['2026-01', 1], ['2027-01', 2]] as [$from, $v]) {
            $this->actingAs($hr)->post('/payroll/pengaturan', ['key' => 'bpjs_employee_percent', 'value' => $v, 'effective_from' => $from])->assertSessionHasNoErrors();
        }
        $this->actingAs($hr)->post('/payroll/pengaturan/'.DB::table('hr_rules')->value('id'), ['decision' => 'approved'])->assertForbidden();
        foreach (DB::table('hr_rules')->pluck('id') as $id) {
            $this->actingAs($fin)->post("/payroll/pengaturan/$id", ['decision' => 'approved'])->assertSessionHasNoErrors();
        }
        $this->staff('Peserta BPJS');
        PayrollService::run('2026-12');
        PayrollService::run('2027-01');
        $this->assertEquals(50000, DB::table('e_payslips')->where('period', '2026-12')->value('bpjs'));
        $this->assertEquals(100000, DB::table('e_payslips')->where('period', '2027-01')->value('bpjs'));
    }

    public function test_18_cannot_approve_own_leave(): void
    {
        $hr = $this->user('hr');
        $e = Entity::for('employees')->newQuery()->create(['nip' => 'HR1', 'name' => 'HR Kepala', 'base_salary' => 1, 'user_id' => (string) $hr->id, 'department_id' => $this->dept($hr), 'is_active' => true]);
        $this->actingAs($hr)->post('/saya/cuti', ['type' => 'cuti', 'start_date' => now()->year.'-04-01', 'end_date' => now()->year.'-04-01']);
        $l = Entity::for('leaves')->newQuery()->where('employee_id', $e->id)->firstOrFail();
        $this->actingAs($hr)->post(route('payroll.leaves.decide', $l->id), ['decision' => 'disetujui'])->assertForbidden();
        $this->assertSame('diajukan', $l->fresh()->status);
    }

    public function test_overtime_needs_approval_before_payroll(): void
    {
        [$u, $e] = $this->staff('Lembur Satu');
        $p = now()->format('Y-m');
        Entity::for('attendance_logs')->newQuery()->create(['user_id' => (string) $u->id, 'work_date' => "$p-01", 'check_in' => '08:00', 'check_out' => '18:00', 'is_active' => true]);
        $this->assertSame(1, HrService::detectOvertime($p));
        $this->assertSame(0.0, PayrollService::attendance($e, null, $p)['overtime_hours']);
        $o = DB::table('overtimes')->first();
        $this->actingAs($this->user('hr'))->post(route('payroll.overtime.decide', $o->id), ['decision' => 'disetujui']); // tanpa atasan → langsung SDM
        $this->assertSame(2.0, PayrollService::attendance($e, null, $p)['overtime_hours']);
    }

    public function test_hr_pages_render(): void
    {
        $head = $this->staff('Kepala Tim')[0];
        [$u] = $this->staff('Anggota Tim', 'nurse', ['department_id' => $this->dept($head), 'contract_end' => today()->addDays(10)->toDateString()]);
        Entity::for('payroll_components')->newQuery()->create(['name' => 'PPh 21', 'kind' => 'deduction', 'calc' => 'pph21', 'value' => 0, 'is_active' => true]);
        PayrollService::run(now()->format('Y-m'));
        $hr = $this->user('hr');
        foreach (['/dashboard', '/payroll', '/payroll/gaji', '/payroll/leaves', '/payroll/pengaturan', '/payroll/kontrak', '/payroll/absensi', '/saya',
            '/e/employees', '/e/licenses', '/e/doctor_fee_rules', '/e/shift_schedules', '/e/positions', '/e/employee_documents', '/e/departments'] as $url) {
            $this->actingAs($hr)->get($url)->assertOk();
        }
        $this->actingAs($this->user('finance'))->get('/finance')->assertOk()->assertSee(route('payroll.finance'));
        $this->actingAs($this->user('finance'))->get('/payroll/finance')->assertOk();
        $this->actingAs($this->user('finance'))->get('/payroll/aturan')->assertOk();
        $this->actingAs($head)->get('/tim')->assertOk();
        $this->actingAs($u)->get('/saya')->assertOk()->assertSee('Sisa cuti');
        $this->actingAs($u)->get('/tim')->assertForbidden();
    }

    public function test_menu_data_saya_for_everyone(): void
    {
        foreach (['finance', 'marketing', 'purchasing'] as $role) {
            $menu = array_column(app(\App\Core\Outlet\MenuBuilder::class)->build($this->user($role)), 'label');
            $this->assertContains('Data Saya', $menu);
        }
        $this->actingAs($this->user('hr'))->get('/payroll')->assertOk()->assertSee('Perizinan')->assertSee('Payroll');
    }
}
