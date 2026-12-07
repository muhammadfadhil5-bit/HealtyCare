<?php

namespace App\Modules\Attendance\Http;

use App\Models\Entity;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AttendanceController extends Controller
{
    /** Peran yang boleh melihat rekap absensi seluruh staf. */
    public const RECAP_ROLES = ['owner', 'outlet_admin', 'hr'];

    private function method(Request $request)
    {
        $key = $request->input('method', 'gps');
        $class = config("erp.attendance.methods.$key") ?? abort(422, 'Metode absensi tidak tersedia.');

        return [$key, app($class)];
    }

    private function today(Request $request)
    {
        return Entity::for('attendance_logs')->newQuery()->where('user_id', (string) $request->user()->id)->where('work_date', today()->toDateString())->first();
    }

    public function index(Request $request)
    {
        $outlet = config('erp.mode') === 'local' ? Outlet::current() : null;

        return view('attendance::index', [
            'today' => $this->today($request), 'outlet' => $outlet,
            'canRecap' => in_array($request->user()->role, self::RECAP_ROLES, true),
            'logs' => Entity::for('attendance_logs')->newQuery()->where('user_id', (string) $request->user()->id)->latest('work_date')->limit(15)->get(),
        ]);
    }

    public function checkIn(Request $request)
    {
        abort_if($this->today($request), 409, 'Sudah absen masuk hari ini.');
        [$key, $m] = $this->method($request);
        $extra = $m->verify($request, config('erp.mode') === 'local' ? Outlet::current() : null);

        Entity::for('attendance_logs')->newQuery()->create($extra + [
            'outlet_id' => config('erp.mode') === 'local' ? Outlet::current()?->id : null,
            'user_id' => (string) $request->user()->id, 'user_name' => $request->user()->name,
            'work_date' => today()->toDateString(), 'check_in' => now()->format('H:i'), 'method' => $key, 'is_active' => true,
        ]);

        return back()->with('status', 'Absen masuk tercatat.');
    }

    public function checkOut(Request $request)
    {
        $log = $this->today($request) ?? abort(409, 'Belum absen masuk.');
        abort_if($log->check_out, 409, 'Sudah absen pulang.');
        [, $m] = $this->method($request);
        $m->verify($request, config('erp.mode') === 'local' ? Outlet::current() : null);
        $log->update(['check_out' => now()->format('H:i')]);

        return back()->with('status', 'Absen pulang tercatat.');
    }

    public function recap(Request $request)
    {
        abort_unless(in_array($request->user()->role, self::RECAP_ROLES, true), 403);
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        $from = $f['from'] ?? today()->startOfMonth()->toDateString();
        $to = $f['to'] ?? today()->toDateString();

        $q = Entity::for('attendance_logs')->newQuery()->whereBetween('work_date', [$from, $to]);
        if (config('erp.mode') === 'local' && ($outlet = Outlet::current())) {
            $q->where('outlet_id', $outlet->id);
        }
        $logs = $q->orderByDesc('work_date')->orderBy('user_name')->get();

        return view('attendance::recap', [
            'from' => $from, 'to' => $to, 'logs' => $logs,
            'summary' => $logs->groupBy('user_id')->map(fn ($g) => [
                'name' => $g->first()->user_name, 'days' => $g->unique('work_date')->count(), 'open' => $g->whereNull('check_out')->count(),
            ])->sortBy('name')->values(),
        ]);
    }
}
