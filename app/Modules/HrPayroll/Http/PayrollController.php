<?php

namespace App\Modules\HrPayroll\Http;

use App\Core\Finance\FinanceOps;
use App\Core\Hr\HrService;
use App\Core\Hr\PayrollService;
use App\Models\Entity;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayrollController extends Controller
{
    /** Halaman depan SDM (Spec HR §6): kartu menu. */
    public function home(Request $request)
    {
        $u = $request->user();
        $count = fn ($t, $w = null) => DB::table($t)->when($w, $w)->count();
        $cards = array_values(array_filter([
            $u->can('hr.salary.view') ? ['Pegawai', $count('e_employees').' pegawai · data, jabatan, outlet, kontrak', route('entity.index', 'employees')] : null,
            ['Kontrak', $count('e_employees', fn ($q) => $q->whereNotNull('contract_end')->where('contract_end', '<=', today()->addDays(30)->toDateString())->where('contract_end', '>=', today()->toDateString())).' kontrak habis dalam 30 hari', route('payroll.contracts')],
            ['Dokumen kepegawaian', $count('e_employee_documents').' dokumen', route('entity.index', 'employee_documents')],
            ['Departemen & jabatan', $count('e_departments').' departemen · '.$count('e_positions').' jabatan', route('entity.index', 'departments')],
            ['Absensi', 'Rekap kehadiran dan titik GPS outlet', route('payroll.attendance')],
            ['Jadwal shift', $count('e_shifts').' shift · '.$count('e_shift_schedules').' jadwal harian', route('entity.index', 'shift_schedules')],
            ['Cuti & lembur', $count('e_leaves', fn ($q) => $q->whereIn('status', ['diajukan', 'menunggu_hr'])).' cuti · '.$count('overtimes', fn ($q) => $q->whereIn('status', ['diajukan', 'menunggu_hr'])).' lembur menunggu', route('payroll.leaves')],
            $u->can('hr.salary.view') ? ['Payroll', $count('e_payslips').' slip gaji · hitung, ajukan, bayar', route('payroll.index')] : null,
            ['Skema fee nakes', $count('e_doctor_fee_rules').' skema', route('entity.index', 'doctor_fee_rules')],
            ['Perizinan', HrService::expiringLicenses(90)->count().' STR/SIP/izin habis dalam 90 hari', route('entity.index', 'licenses')],
            ['Jadwal praktik dokter', $count('e_doctor_schedules').' jadwal', route('entity.index', 'doctor_schedules')],
            $u->can('hr.salary.view') ? ['Pengaturan', 'PPh 21, BPJS, jatah cuti, komponen gaji', route('payroll.settings')] : null,
        ]));

        return view('hrpayroll::home', ['cards' => $cards]);
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->can('hr.salary.view'), 403);
        $period = (string) $request->query('periode', now()->format('Y-m'));
        $slips = Entity::for('payslips')->newQuery()->where('period', $period)->get();

        return view('hrpayroll::index', [
            'period' => $period, 'slips' => $slips,
            'periods' => DB::table('e_payslips')->select('period', DB::raw('count(*) n'), DB::raw('min(status) s1'), DB::raw('max(status) s2'))->groupBy('period')->orderByDesc('period')->limit(12)->get(),
            'names' => Entity::for('employees')->newQuery()->pluck('name', 'id'),
            'banks' => Entity::for('bank_accounts')->newQuery()->pluck('name', 'id'),
        ]);
    }

    public function run(Request $request)
    {
        abort_unless($request->user()->can('hr.payroll.run'), 403);
        $period = $request->validate(['period' => 'required|string'])['period'];
        $n = $request->boolean('recalc') ? PayrollService::recalc($period) : PayrollService::run($period);
        FinanceOps::audit('payslips', $period, $request->boolean('recalc') ? 'recalculated' : 'calculated', ['count' => $n]);

        return redirect()->route('payroll.index', ['periode' => $period])->with('status', "$n slip gaji dibuat (Draf).");
    }

    public function submit(Request $request)
    {
        abort_unless($request->user()->can('hr.payroll.run'), 403);
        $period = $request->validate(['period' => 'required|string'])['period'];
        $n = PayrollService::submit($period, $request->user());
        FinanceOps::audit('payslips', $period, 'submitted', ['count' => $n]);

        return back()->with('status', "$n slip diajukan ke Finance.");
    }

    public function decide(Request $request)
    {
        abort_unless($request->user()->can('hr.payroll.approve'), 403);
        $d = $request->validate(['period' => 'required|string', 'decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:300']);
        $n = PayrollService::decide($d['period'], $request->user(), $d['decision'] === 'approve', $d['reason'] ?? null);
        FinanceOps::audit('payslips', $d['period'], $d['decision'] === 'approve' ? 'approved' : 'rejected', ['count' => $n, 'reason' => $d['reason'] ?? null]);

        return back()->with('status', $d['decision'] === 'approve' ? "$n slip disetujui." : "$n slip dikembalikan ke Draf.");
    }

    public function pay(Request $request)
    {
        abort_unless($request->user()->can('hr.payroll.pay'), 403);
        $d = $request->validate(['period' => 'required|string', 'bank_account_id' => 'nullable|string', 'paid_at' => 'required|date']);
        $n = PayrollService::pay($d['period'], $request->user(), $d['bank_account_id'] ?? null, $d['paid_at']);
        FinanceOps::audit('payslips', $d['period'], 'paid', ['count' => $n]);

        return back()->with('status', "$n slip ditandai Dibayar; jurnal gaji dibuat.");
    }

    public function slip(Request $request, string $id)
    {
        return app(SelfServiceController::class)->slip($request, $id);
    }

    /** Pengaturan (Spec HR §4.8): HR mengusulkan, Finance menyetujui; aturan lama tetap disimpan. */
    public function settings(Request $request)
    {
        abort_unless($request->user()->can('hr.salary.view'), 403);
        $period = now()->format('Y-m');

        return view('hrpayroll::settings', [
            'rules' => DB::table('hr_rules')->orderByDesc('effective_from')->orderByDesc('created_at')->limit(50)->get(),
            'current' => collect(HrService::RULE_LABELS)->map(fn ($l, $k) => HrService::rule($k, $period)),
            'labels' => HrService::RULE_LABELS, 'hasPph' => DB::table('e_payroll_components')->where('calc', 'pph21')->where('is_active', true)->exists(),
            'users' => DB::table('users')->pluck('name', 'id'),
        ]);
    }

    public function proposeRule(Request $request)
    {
        abort_unless($request->user()->can('hr.rules.manage'), 403);
        $d = $request->validate(['key' => 'required|in:'.implode(',', array_keys(HrService::RULE_LABELS)), 'value' => 'required|numeric|min:0', 'effective_from' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        DB::table('hr_rules')->insert($d + ['id' => (string) Str::uuid(), 'status' => 'pending', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        FinanceOps::audit('hr_rules', $d['key'], 'proposed', $d);

        return back()->with('status', 'Perubahan aturan diajukan ke Finance.');
    }

    public function decideRule(Request $request, string $id)
    {
        abort_unless($request->user()->can('hr.rules.approve'), 403);
        $d = $request->validate(['decision' => 'required|in:approved,rejected', 'reason' => 'nullable|string|max:300']);
        $rule = DB::table('hr_rules')->where('id', $id)->where('status', 'pending')->first() ?? abort(409, 'Aturan sudah diputuskan.');
        abort_if((int) $rule->created_by === $request->user()->id, 403, 'Anda tidak dapat menyetujui pengajuan Anda sendiri.');
        DB::table('hr_rules')->where('id', $id)->update(['status' => $d['decision'], 'approved_by' => $request->user()->id, 'reject_reason' => $d['reason'] ?? null, 'updated_at' => now()]);
        FinanceOps::audit('hr_rules', $rule->key, $d['decision'], ['value' => $rule->value, 'effective_from' => $rule->effective_from]);

        return back()->with('status', $d['decision'] === 'approved' ? 'Aturan disetujui.' : 'Aturan ditolak.');
    }

    /** Isi komponen PPh 21 (TER) bila belum ada. BPJS diatur lewat Pengaturan (tarif berlaku per periode). */
    public function seedDefaults(Request $request)
    {
        abort_unless($request->user()->can('hr.rules.manage'), 403);
        $n = 0;
        if (! Entity::for('payroll_components')->newQuery()->where('calc', 'pph21')->exists()) {
            Entity::for('payroll_components')->newQuery()->create(['name' => 'PPh 21', 'kind' => 'deduction', 'calc' => 'pph21', 'value' => 0, 'is_active' => true]);
            $n++;
        }

        return back()->with('status', $n ? 'Komponen PPh 21 (TER) ditambahkan.' : 'Komponen PPh 21 sudah ada.');
    }

    public function contracts()
    {
        return view('hrpayroll::contracts', [
            'rows' => Entity::for('employees')->newQuery()->whereNotNull('contract_end')->orderBy('contract_end')->get(),
            'exits' => Entity::for('employees')->newQuery()->where('status', 'keluar')->orderByDesc('exit_date')->limit(30)->get(),
            'active' => Entity::for('employees')->newQuery()->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))->orderBy('name')->get(['id', 'name', 'nip']),
        ]);
    }

    public function markExit(Request $request)
    {
        abort_unless($request->user()->can('hr.employees.manage'), 403);
        $d = $request->validate(['employee_id' => 'required|string', 'exit_date' => 'required|date', 'exit_reason' => 'required|string|max:200']);
        $emp = Entity::for('employees')->newQuery()->findOrFail($d['employee_id']);
        HrService::markExit($emp, $d['exit_date'], $d['exit_reason']);
        FinanceOps::audit('employees', (string) $emp->id, 'exited', $d);

        return back()->with('status', "{$emp->name} ditandai keluar per {$d['exit_date']}.");
    }

    /** Absensi: rekap per outlet & periode, serta titik dan radius GPS outlet (keputusan 5). */
    public function attendance(Request $request)
    {
        $period = (string) $request->query('periode', now()->format('Y-m'));
        $logs = DB::table('e_attendance_logs')->where('work_date', 'like', "$period%")->get();

        return view('hrpayroll::attendance', [
            'period' => $period,
            'recap' => $logs->groupBy('user_id')->map(fn ($g) => (object) ['name' => $g->first()->user_name, 'outlet' => $g->first()->outlet_id, 'days' => $g->unique('work_date')->count()])->sortBy('name'),
            'outlets' => Outlet::orderBy('name')->get(),
            'absentToday' => self::absentToday(),
        ]);
    }

    public static function absentToday()
    {
        $present = DB::table('e_attendance_logs')->where('work_date', today()->toDateString())->pluck('user_id')->map(fn ($v) => (string) $v)->all();

        return Entity::for('employees')->newQuery()->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'aktif'))->whereNotNull('user_id')->get()
            ->reject(fn ($e) => in_array((string) $e->user_id, $present, true))->values();
    }

    public function saveGeofence(Request $request, Outlet $outlet)
    {
        abort_unless($request->user()->can('hr.employees.manage'), 403);
        $d = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180', 'geofence_m' => 'required|integer|min:10|max:5000']);
        $outlet->update($d);
        FinanceOps::audit('outlets', (string) $outlet->id, 'geofence_updated', $d);

        return back()->with('status', "Titik absen {$outlet->name} disimpan.");
    }
}
