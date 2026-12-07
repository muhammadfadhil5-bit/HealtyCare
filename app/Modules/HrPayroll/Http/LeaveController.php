<?php

namespace App\Modules\HrPayroll\Http;

use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;

/** Persetujuan cuti dengan jatah tahunan. Hanya jenis "cuti" yang memotong jatah (sakit/izin tidak). */
class LeaveController extends Controller
{
    public const ANNUAL_QUOTA = 12;

    public function index()
    {
        $names = Entity::for('employees')->newQuery()->pluck('name', 'id');
        $pending = Entity::for('leaves')->newQuery()->where('status', 'diajukan')->orderBy('start_date')->get();

        return view('hrpayroll::leaves', ['pending' => $pending, 'names' => $names, 'used' => fn ($empId) => self::usedDays($empId, (int) now()->year), 'quota' => self::ANNUAL_QUOTA, 'days' => fn ($l) => self::days($l)]);
    }

    public function decide(Request $request, string $id)
    {
        $d = $request->validate(['decision' => 'required|in:disetujui,ditolak', 'notes' => 'nullable|string|max:300']);
        $l = Entity::for('leaves')->newQuery()->findOrFail($id);
        abort_unless($l->status === 'diajukan', 409, 'Pengajuan sudah diputuskan.');

        if ($d['decision'] === 'disetujui' && $l->type === 'cuti') {
            $year = Carbon::parse($l->start_date)->year;
            $remaining = self::ANNUAL_QUOTA - self::usedDays($l->employee_id, $year);
            if (self::days($l) > $remaining) {
                return back()->withErrors(['leave' => "Sisa jatah cuti $year tinggal $remaining hari; pengajuan ".self::days($l).' hari.']);
            }
        }
        $l->update(['status' => $d['decision'], 'notes' => trim(($l->notes ? $l->notes."\n" : '').($d['notes'] ?? ''))]);

        return back()->with('status', 'Pengajuan '.$d['decision'].'.');
    }

    public static function days($l): int
    {
        return Carbon::parse($l->start_date)->diffInDays(Carbon::parse($l->end_date)) + 1;
    }

    public static function usedDays(string $employeeId, int $year): int
    {
        return Entity::for('leaves')->newQuery()->where('employee_id', $employeeId)->where('type', 'cuti')->where('status', 'disetujui')->whereYear('start_date', $year)->get()->sum(fn ($l) => self::days($l));
    }
}
