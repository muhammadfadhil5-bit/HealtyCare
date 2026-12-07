<?php

namespace App\Core\Hr;

use App\Core\Notify\NotificationService;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Spec HR / SDM: pegawai ↔ akun, atasan langsung, aturan berlaku per periode, pegawai keluar, lembur, pengingat izin. */
class HrService
{
    public const RULE_DEFAULTS = ['bpjs_employee_percent' => 0, 'bpjs_company_percent' => 0, 'leave_quota' => 12];

    public const RULE_LABELS = ['bpjs_employee_percent' => 'BPJS bagian pegawai (% gaji pokok)', 'bpjs_company_percent' => 'BPJS bagian perusahaan (% gaji pokok)', 'leave_quota' => 'Jatah cuti per tahun (hari)'];

    public static function employeeOf(?User $user)
    {
        return $user ? Entity::for('employees')->newQuery()->where('user_id', (string) $user->id)->first() : null;
    }

    /** Atasan langsung (PT-11): kepala departemen pegawai, atau Admin Outlet di outlet tugas pegawai. */
    public static function isSupervisorOf(User $user, $employee): bool
    {
        if ((string) $employee->user_id === (string) $user->id) {
            return false;
        }
        if ($employee->department_id && DB::table('e_departments')->where('id', $employee->department_id)->value('head_user_id') === (string) $user->id) {
            return true;
        }

        return $user->hasPermission('hr.team.approve') && $user->outlet_id && (string) $employee->outlet_id === (string) $user->outlet_id;
    }

    /** Id pegawai yang atasannya $user. */
    public static function subordinateIds(User $user): array
    {
        $depts = DB::table('e_departments')->where('head_user_id', (string) $user->id)->pluck('id')->all();
        $q = DB::table('e_employees')->where(function ($w) use ($depts, $user) {
            $w->whereIn('department_id', $depts ?: ['-']);
            if ($user->hasPermission('hr.team.approve') && $user->outlet_id) {
                $w->orWhere('outlet_id', (string) $user->outlet_id);
            }
        })->where(fn ($w) => $w->whereNull('user_id')->orWhere('user_id', '!=', (string) $user->id));

        return $q->pluck('id')->all();
    }

    public static function isSupervisor(User $user): bool
    {
        return DB::table('e_departments')->where('head_user_id', (string) $user->id)->exists() || $user->hasPermission('hr.team.approve');
    }

    /** Nilai aturan (disetujui Finance) yang berlaku untuk periode YYYY-MM. */
    public static function rule(string $key, string $period): float
    {
        $v = DB::table('hr_rules')->where('key', $key)->where('status', 'approved')->where('effective_from', '<=', $period)->orderByDesc('effective_from')->orderByDesc('updated_at')->value('value');

        return $v === null ? (float) self::RULE_DEFAULTS[$key] : (float) $v;
    }

    public static function leaveQuota(int $year): int
    {
        return (int) self::rule('leave_quota', sprintf('%04d-12', $year));
    }

    /** Keputusan 9: pegawai keluar → akun nonaktif (hari ini atau saat tanggal keluar tiba). Data tetap disimpan. */
    public static function markExit($employee, string $date, string $reason): void
    {
        $employee->update(['status' => 'keluar', 'exit_date' => $date, 'exit_reason' => $reason]);
        self::processExits();
    }

    public static function processExits(): int
    {
        $n = 0;
        foreach (DB::table('e_employees')->where('status', 'keluar')->where('exit_date', '<=', today()->toDateString())->whereNotNull('user_id')->get() as $e) {
            $n += User::whereKey($e->user_id)->where('is_active', true)->update(['is_active' => false]);
            if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $e->user_id)->delete();
            }
        }

        return $n;
    }

    public static function hasExited(User $user): bool
    {
        return DB::table('e_employees')->where('user_id', (string) $user->id)->where('status', 'keluar')->where('exit_date', '<=', today()->toDateString())->exists();
    }

    /** Lembur otomatis (keputusan 11): jam pulang melewati akhir shift → baris "diajukan" menunggu atasan lalu SDM. */
    public static function detectOvertime(string $period): int
    {
        $shifts = Entity::for('shifts')->newQuery()->get()->keyBy('id');
        $n = 0;
        foreach (Entity::for('employees')->newQuery()->whereNotNull('user_id')->get() as $emp) {
            foreach (DB::table('e_attendance_logs')->where('user_id', (string) $emp->user_id)->where('work_date', 'like', "$period%")->get()->unique('work_date') as $l) {
                $shift = $shifts[self::shiftIdOn($emp, (string) $l->work_date)] ?? null;
                $hours = self::overtimeHours($l, $shift);
                if ($hours > 0 && ! DB::table('overtimes')->where('employee_id', $emp->id)->where('work_date', $l->work_date)->exists()) {
                    DB::table('overtimes')->insert(['id' => (string) Str::uuid(), 'employee_id' => $emp->id, 'work_date' => $l->work_date, 'hours' => $hours, 'status' => 'diajukan', 'created_at' => now(), 'updated_at' => now()]);
                    $n++;
                }
            }
        }

        return $n;
    }

    public static function shiftIdOn($emp, string $date): ?string
    {
        return DB::table('e_shift_schedules')->where('employee_id', $emp->id)->where('work_date', $date)->value('shift_id') ?? $emp->shift_id;
    }

    public static function overtimeHours($log, $shift): float
    {
        $in = self::minutes($log->check_in ?? null);
        $out = self::minutes($log->check_out ?? null);
        if ($in === null || $out === null || $out <= $in) {
            return 0.0;
        }
        $len = $shift ? max(1, self::minutes($shift->end_time) - self::minutes($shift->start_time)) : 480;

        return round(max(0, ($out - $in) - $len) / 60, 2);
    }

    public static function minutes(?string $hhmm): ?int
    {
        if (! $hhmm || ! preg_match('/(\d{1,2}):(\d{2})/', $hhmm, $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** Izin yang habis dalam $days hari (termasuk yang sudah habis). */
    public static function expiringLicenses(int $days = 90)
    {
        return Entity::for('licenses')->newQuery()->where('is_active', true)->whereNotNull('expires_on')
            ->where('expires_on', '<=', today()->addDays($days)->toDateString())->orderBy('expires_on')->get();
    }

    /** PT-12: pengingat ke SDM 90, 60, dan 30 hari sebelum habis; satu kali per ambang. */
    public static function sendLicenseReminders(): int
    {
        $sent = 0;
        $hr = User::where('role', 'hr')->where('is_active', true)->get();
        foreach (self::expiringLicenses(90) as $l) {
            $left = today()->diffInDays(Carbon::parse($l->expires_on), false);
            foreach ([30, 60, 90] as $d) {
                if ($left <= $d) {
                    if (! DB::table('license_reminders')->where('license_id', $l->id)->where('days', $d)->exists()) {
                        DB::table('license_reminders')->insert(['license_id' => $l->id, 'days' => $d, 'created_at' => now(), 'updated_at' => now()]);
                        foreach ($hr as $u) {
                            NotificationService::send($u->contact ?: $u->email, strtoupper((string) $l->kind)." {$l->number} habis ".Carbon::parse($l->expires_on)->translatedFormat('j M Y')." ($left hari lagi).");
                        }
                        $sent++;
                    }
                    break;
                }
            }
        }

        return $sent;
    }
}
