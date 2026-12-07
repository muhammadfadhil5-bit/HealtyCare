<?php

namespace App\Modules\HrPayroll\Http;

use App\Core\Hr\HrService;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Spec HR §6 "Data Saya": jadwal shift, absensi, sisa cuti, pengajuan cuti/sakit/izin, slip gaji sendiri. */
class SelfServiceController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $emp = HrService::employeeOf($user);
        $year = (int) now()->year;
        $data = ['emp' => $emp, 'year' => $year, 'quota' => HrService::leaveQuota($year), 'used' => 0, 'schedule' => collect(), 'attendance' => collect(), 'leaves' => collect(), 'slips' => collect(), 'shift' => null];
        if ($emp) {
            $data['used'] = LeaveController::usedDays($emp->id, $year);
            $data['shift'] = $emp->shift_id ? Entity::for('shifts')->newQuery()->find($emp->shift_id) : null;
            $shiftNames = Entity::for('shifts')->newQuery()->pluck('name', 'id');
            $data['schedule'] = DB::table('e_shift_schedules')->where('employee_id', $emp->id)->where('work_date', '>=', today()->toDateString())->orderBy('work_date')->limit(14)->get()
                ->map(fn ($s) => (object) ['date' => $s->work_date, 'shift' => $shiftNames[$s->shift_id] ?? '-']);
            $data['leaves'] = Entity::for('leaves')->newQuery()->where('employee_id', $emp->id)->latest()->limit(20)->get();
            $data['slips'] = Entity::for('payslips')->newQuery()->where('employee_id', $emp->id)->whereIn('status', ['disetujui', 'dibayar'])->orderByDesc('period')->get();
        }
        $data['attendance'] = DB::table('e_attendance_logs')->where('user_id', (string) $user->id)->where('work_date', '>=', now()->startOfMonth()->toDateString())->orderByDesc('work_date')->get();

        return view('hrpayroll::self', $data);
    }

    public function requestLeave(Request $request)
    {
        $emp = HrService::employeeOf($request->user());
        abort_unless($emp, 422, 'Akun Anda belum terhubung ke data pegawai. Hubungi SDM.');
        $d = $request->validate(['type' => 'required|in:cuti,sakit,izin', 'start_date' => 'required|date', 'end_date' => 'required|date|after_or_equal:start_date',
            'notes' => 'nullable|string|max:300', 'attachment' => 'nullable|file|max:4096']);
        if ($d['type'] === 'cuti') {
            $year = Carbon::parse($d['start_date'])->year;
            $remaining = HrService::leaveQuota($year) - LeaveController::usedDays($emp->id, $year);
            $days = (int) Carbon::parse($d['start_date'])->diffInDays(Carbon::parse($d['end_date'])) + 1;
            if ($days > $remaining) {
                return back()->withErrors(['leave' => "Sisa jatah cuti $year tinggal $remaining hari; pengajuan $days hari."])->withInput();
            }
        }
        $path = $request->file('attachment')?->store('leaves');
        Entity::for('leaves')->newQuery()->create(['employee_id' => $emp->id, 'type' => $d['type'], 'start_date' => $d['start_date'], 'end_date' => $d['end_date'],
            'notes' => $d['notes'] ?? null, 'attachment' => $path, 'status' => 'diajukan', 'requested_by' => $request->user()->id, 'is_active' => true]);

        return back()->with('status', 'Pengajuan terkirim ke atasan.');
    }

    /** Slip sendiri; slip orang lain hanya untuk pemegang hr.salary.view. */
    public function slip(Request $request, string $id)
    {
        $slip = Entity::for('payslips')->newQuery()->findOrFail($id);
        $emp = Entity::for('employees')->newQuery()->find($slip->employee_id);
        $own = $emp && (string) $emp->user_id === (string) $request->user()->id && in_array($slip->status, ['disetujui', 'dibayar'], true);
        abort_unless($own || $request->user()->can('hr.salary.view'), 403);

        return view('hrpayroll::slip', ['slip' => $slip, 'emp' => $emp]);
    }
}
