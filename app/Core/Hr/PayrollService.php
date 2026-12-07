<?php

namespace App\Core\Hr;

use App\Models\Entity;

/** Slip gaji dari komponen gaji kustom. Idempotent per (periode, karyawan). */
class PayrollService
{
    public static function run(string $period): int
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $period), 422, 'Periode harus YYYY-MM.');
        $components = Entity::for('payroll_components')->newQuery()->where('is_active', true)->get();
        $shifts = Entity::for('shifts')->newQuery()->get()->keyBy('id');
        $created = 0;

        foreach (Entity::for('employees')->newQuery()->where('is_active', true)->get() as $emp) {
            if (Entity::for('payslips')->newQuery()->where('period', $period)->where('employee_id', $emp->id)->exists()) {
                continue;
            }
            $base = (float) $emp->base_salary;
            $att = self::attendance($emp, $shifts[$emp->shift_id] ?? null, $period);
            $gross = $base;
            $deduct = 0.0;
            $detail = ["Gaji pokok: $base"];

            // 1) komponen biasa  2) PPh 21 dihitung terakhir dari bruto
            foreach ($components->where('calc', '!=', 'pph21') as $c) {
                $v = match ($c->calc) {
                    'percent_base' => $base * (float) $c->value / 100,
                    'per_day' => (float) $c->value * $att['days'],
                    'overtime_hour' => (float) $c->value * $att['overtime_hours'],
                    'late_minute' => (float) $c->value * $att['late_minutes'],
                    default => (float) $c->value,
                };
                $c->kind === 'earning' ? $gross += $v : $deduct += $v;
                $detail[] = ($c->kind === 'earning' ? '+' : '-')." {$c->name}: ".round($v, 2);
            }
            foreach ($components->where('calc', 'pph21') as $c) {
                $v = Pph21::monthly($gross, $emp->ptkp_status ?: 'TK0');
                $deduct += $v;
                $detail[] = "- {$c->name} (perkiraan, PTKP ".($emp->ptkp_status ?: 'TK0')."): $v";
            }

            Entity::for('payslips')->newQuery()->create([
                'period' => $period, 'employee_id' => $emp->id, 'gross' => round($gross, 2), 'deductions' => round($deduct, 2),
                'net' => round($gross - $deduct, 2),
                'detail' => implode("\n", $detail)."\nHari hadir: {$att['days']} · Lembur: {$att['overtime_hours']} jam · Terlambat: {$att['late_minutes']} menit", 'is_active' => true,
            ]);
            $created++;
        }

        return $created;
    }

    /** Hari hadir, jam lembur (di atas durasi shift; tanpa shift = 8 jam) dan menit terlambat (setelah jam mulai shift). */
    public static function attendance($emp, $shift, string $period): array
    {
        $out = ['days' => 0, 'overtime_hours' => 0.0, 'late_minutes' => 0];
        if (! $emp->user_id) {
            return $out;
        }
        $shiftStart = $shift ? self::minutes($shift->start_time) : null;
        $shiftLen = $shift ? max(1, self::minutes($shift->end_time) - self::minutes($shift->start_time)) : 480;
        $ot = 0;
        $logs = Entity::for('attendance_logs')->newQuery()->where('user_id', (string) $emp->user_id)->where('work_date', 'like', "$period%")->get()->unique('work_date');
        foreach ($logs as $l) {
            $out['days']++;
            $in = self::minutes($l->check_in);
            if ($shiftStart !== null && $in !== null && $in > $shiftStart) {
                $out['late_minutes'] += $in - $shiftStart;
            }
            $o = self::minutes($l->check_out);
            if ($in !== null && $o !== null && $o > $in) {
                $ot += max(0, ($o - $in) - $shiftLen);
            }
        }
        $out['overtime_hours'] = round($ot / 60, 2);

        return $out;
    }

    private static function minutes(?string $hhmm): ?int
    {
        if (! $hhmm || ! preg_match('/^(\d{1,2}):(\d{2})/', $hhmm, $m)) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }
}
