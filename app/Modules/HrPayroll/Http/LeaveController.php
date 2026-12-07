<?php

namespace App\Modules\HrPayroll\Http;

use App\Core\Hr\HrService;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Spec HR §4.4–4.5: cuti/sakit/izin dan lembur disetujui atasan langsung, lalu SDM. Hanya jenis "cuti" yang memotong jatah.
 * Ditolak di tahap mana pun = selesai (Ditolak). Pengaju tidak boleh menyetujui pengajuannya sendiri.
 */
class LeaveController extends Controller
{
    public const ANNUAL_QUOTA = 12; // nilai awal; jatah berlaku diatur di Pengaturan SDM (hr_rules.leave_quota)

    /** Halaman SDM: pengajuan yang sudah lolos atasan (atau tanpa atasan). */
    public function index()
    {
        HrService::detectOvertime(now()->format('Y-m'));
        HrService::detectOvertime(now()->subMonth()->format('Y-m'));
        $emps = Entity::for('employees')->newQuery()->get()->keyBy('id');
        $atHr = fn ($status, $empId) => $status === 'menunggu_hr' || ($status === 'diajukan' && isset($emps[$empId]) && ! self::hasSupervisor($emps[$empId]));
        $leaves = Entity::for('leaves')->newQuery()->whereIn('status', ['diajukan', 'menunggu_hr'])->orderBy('start_date')->get();
        $overtimes = DB::table('overtimes')->whereIn('status', ['diajukan', 'menunggu_hr'])->orderBy('work_date')->get();

        return view('hrpayroll::leaves', [
            'pending' => $leaves->filter(fn ($l) => $atHr($l->status, $l->employee_id))->values(),
            'waiting' => $leaves->reject(fn ($l) => $atHr($l->status, $l->employee_id))->values(),
            'overtimes' => $overtimes->filter(fn ($o) => $atHr($o->status, $o->employee_id))->values(),
            'overtimesWaiting' => $overtimes->reject(fn ($o) => $atHr($o->status, $o->employee_id))->count(),
            'names' => $emps->map->name, 'used' => fn ($empId) => self::usedDays($empId, (int) now()->year), 'quota' => HrService::leaveQuota((int) now()->year), 'days' => fn ($l) => self::days($l),
            'mode' => 'hr',
        ]);
    }

    /** Persetujuan Tim: pengajuan bawahan yang menunggu atasan. */
    public function team(Request $request)
    {
        $user = $request->user();
        abort_unless(HrService::isSupervisor($user), 403);
        HrService::detectOvertime(now()->format('Y-m'));
        $ids = HrService::subordinateIds($user);

        return view('hrpayroll::leaves', [
            'pending' => Entity::for('leaves')->newQuery()->whereIn('employee_id', $ids ?: ['-'])->where('status', 'diajukan')->orderBy('start_date')->get(),
            'waiting' => collect(), 'overtimesWaiting' => 0,
            'overtimes' => DB::table('overtimes')->whereIn('employee_id', $ids ?: ['-'])->where('status', 'diajukan')->orderBy('work_date')->get(),
            'names' => Entity::for('employees')->newQuery()->pluck('name', 'id'), 'used' => fn ($empId) => self::usedDays($empId, (int) now()->year),
            'quota' => HrService::leaveQuota((int) now()->year), 'days' => fn ($l) => self::days($l), 'mode' => 'team',
        ]);
    }

    public static function hasSupervisor($employee): bool
    {
        if ($employee->department_id && DB::table('e_departments')->where('id', $employee->department_id)->whereNotNull('head_user_id')->where('head_user_id', '!=', '')
            ->where('head_user_id', '!=', (string) $employee->user_id)->exists()) {
            return true;
        }

        return $employee->outlet_id && User::where('role', 'outlet_admin')->where('outlet_id', $employee->outlet_id)->where('is_active', true)
            ->where('id', '!=', (int) $employee->user_id)->exists();
    }

    /** Tahap atasan atau SDM, tergantung siapa yang memutuskan. */
    public function decide(Request $request, string $id)
    {
        $d = $request->validate(['decision' => 'required|in:disetujui,ditolak', 'notes' => 'nullable|string|max:300']);
        $l = Entity::for('leaves')->newQuery()->findOrFail($id);
        $emp = Entity::for('employees')->newQuery()->findOrFail($l->employee_id);
        $user = $request->user();
        abort_if((string) $emp->user_id === (string) $user->id || (string) $l->requested_by === (string) $user->id, 403, 'Anda tidak dapat menyetujui pengajuan Anda sendiri.');
        $notes = trim(($l->notes ? $l->notes."\n" : '').($d['notes'] ?? ''));

        if ($l->status === 'diajukan' && self::hasSupervisor($emp)) {
            abort_unless(HrService::isSupervisorOf($user, $emp), 403, 'Pengajuan ini menunggu persetujuan atasan langsung.');
            $l->update(['status' => $d['decision'] === 'disetujui' ? 'menunggu_hr' : 'ditolak', 'supervisor_by' => $user->id, 'notes' => $notes]);

            return back()->with('status', $d['decision'] === 'disetujui' ? 'Disetujui atasan, diteruskan ke SDM.' : 'Pengajuan ditolak.');
        }
        abort_unless(in_array($l->status, ['diajukan', 'menunggu_hr'], true), 409, 'Pengajuan sudah diputuskan.');
        abort_unless($user->can('hr.view'), 403);

        if ($d['decision'] === 'disetujui' && $l->type === 'cuti') {
            $year = Carbon::parse($l->start_date)->year;
            $remaining = HrService::leaveQuota($year) - self::usedDays($l->employee_id, $year);
            if (self::days($l) > $remaining) {
                return back()->withErrors(['leave' => "Sisa jatah cuti $year tinggal $remaining hari; pengajuan ".self::days($l).' hari.']);
            }
        }
        $l->update(['status' => $d['decision'], 'hr_by' => $user->id, 'notes' => $notes]);

        return back()->with('status', 'Pengajuan '.$d['decision'].'.');
    }

    public function decideOvertime(Request $request, string $id)
    {
        $d = $request->validate(['decision' => 'required|in:disetujui,ditolak']);
        $o = DB::table('overtimes')->where('id', $id)->first() ?? abort(404);
        $emp = Entity::for('employees')->newQuery()->findOrFail($o->employee_id);
        $user = $request->user();
        abort_if((string) $emp->user_id === (string) $user->id, 403, 'Anda tidak dapat menyetujui pengajuan Anda sendiri.');
        if ($o->status === 'diajukan' && self::hasSupervisor($emp)) {
            abort_unless(HrService::isSupervisorOf($user, $emp), 403, 'Lembur ini menunggu persetujuan atasan langsung.');
            DB::table('overtimes')->where('id', $id)->update(['status' => $d['decision'] === 'disetujui' ? 'menunggu_hr' : 'ditolak', 'supervisor_by' => $user->id, 'updated_at' => now()]);
        } else {
            abort_unless(in_array($o->status, ['diajukan', 'menunggu_hr'], true), 409, 'Lembur sudah diputuskan.');
            abort_unless($user->can('hr.view'), 403);
            DB::table('overtimes')->where('id', $id)->update(['status' => $d['decision'], 'hr_by' => $user->id, 'updated_at' => now()]);
        }

        return back()->with('status', 'Lembur '.($d['decision'] === 'disetujui' ? 'disetujui.' : 'ditolak.'));
    }

    public static function days($l): int
    {
        return (int) Carbon::parse($l->start_date)->diffInDays(Carbon::parse($l->end_date)) + 1;
    }

    public static function usedDays(string $employeeId, int $year): int
    {
        return Entity::for('leaves')->newQuery()->where('employee_id', $employeeId)->where('type', 'cuti')->where('status', 'disetujui')->whereYear('start_date', $year)->get()->sum(fn ($l) => self::days($l));
    }
}
