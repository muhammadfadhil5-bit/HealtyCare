<?php

namespace App\Core\Hr;

use App\Core\Finance\AutoJournal;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Spec HR §4.6: HR menghitung (Draf) → ajukan (Menunggu) → Finance setuju/tolak → Finance tandai Dibayar + jurnal gaji.
 * Slip idempotent per (periode, karyawan). Slip yang sudah diajukan/dibayar tidak dihitung ulang.
 */
class PayrollService
{
    public static function check(string $period): void
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $period), 422, 'Periode harus YYYY-MM.');
    }

    public static function run(string $period): int
    {
        self::check($period);
        $components = Entity::for('payroll_components')->newQuery()->where('is_active', true)->get();
        $shifts = Entity::for('shifts')->newQuery()->get()->keyBy('id');
        $start = Carbon::parse("$period-01");
        $end = $start->copy()->endOfMonth();
        $bpjsPct = HrService::rule('bpjs_employee_percent', $period);
        $bpjsCoPct = HrService::rule('bpjs_company_percent', $period);
        $created = 0;

        foreach (Entity::for('employees')->newQuery()->where('is_active', true)->get() as $emp) {
            $exit = $emp->status === 'keluar' && $emp->exit_date ? Carbon::parse($emp->exit_date) : null;
            if ($exit && $exit->lt($start)) {
                continue;
            }
            if (Entity::for('payslips')->newQuery()->where('period', $period)->where('employee_id', $emp->id)->exists()) {
                continue;
            }
            $base = (float) $emp->base_salary;
            $detail = [];
            // PT-10: bulan terakhir pegawai keluar dihitung prorata sampai tanggal keluar.
            if ($exit && $exit->lte($end)) {
                $base = round($base * $exit->day / $end->day, 2);
                $detail[] = "Gaji pokok prorata s/d {$exit->toDateString()}: $base";
            } else {
                $detail[] = "Gaji pokok: $base";
            }
            $att = self::attendance($emp, $shifts[$emp->shift_id] ?? null, $period);
            $gross = $base;
            $deduct = 0.0;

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

            // PT-6: fee nakes yang belum dibayar masuk slip.
            $fees = $emp->user_id ? Entity::for('doctor_fees')->newQuery()->where('doctor_id', (string) $emp->user_id)->where('status', 'unpaid')
                ->whereNull('payslip_id')->where('created_at', '<=', $end->copy()->endOfDay())
                ->whereIn('id', \App\Core\Integration\IntegrationService::verifiedFeeIds())->get() : collect(); // Spec Integrasi §5.3: hanya fee yang disahkan Finance
            $feeTotal = round((float) $fees->sum('amount'), 2);
            if ($feeTotal != 0.0) {
                $gross += $feeTotal;
                $detail[] = "+ Fee nakes ({$fees->count()} tindakan): $feeTotal";
            }

            $bpjs = round($base * $bpjsPct / 100, 2);
            if ($bpjs > 0) {
                $deduct += $bpjs;
                $detail[] = "- BPJS bagian pegawai ($bpjsPct%): $bpjs";
            }
            $bpjsCo = round($base * $bpjsCoPct / 100, 2);

            $pph = 0.0;
            if ($components->where('calc', 'pph21')->isNotEmpty()) {
                $ptkp = $emp->ptkp_status ?: 'TK0';
                if ((int) $start->month === 12) {
                    $prev = DB::table('e_payslips')->where('employee_id', $emp->id)->where('period', 'like', $start->year.'-%')->where('period', '<', $period);
                    $pph = Pph21::december((float) (clone $prev)->sum('gross') + $gross, (float) (clone $prev)->sum('pph21'), $ptkp);
                    $detail[] = "- PPh 21 Desember (setahun Pasal 17, PTKP $ptkp): $pph";
                } else {
                    $pph = Pph21::ter($gross, $ptkp);
                    $detail[] = "- PPh 21 TER kategori ".(Pph21::CATEGORY[$ptkp] ?? 'A').' '.Pph21::terRate($gross, $ptkp)."% (PTKP $ptkp): $pph";
                }
                $deduct += $pph;
            }

            $slip = Entity::for('payslips')->newQuery()->create([
                'period' => $period, 'employee_id' => $emp->id, 'gross' => round($gross, 2), 'deductions' => round($deduct, 2), 'net' => round($gross - $deduct, 2),
                'pph21' => $pph, 'bpjs' => $bpjs, 'bpjs_company' => $bpjsCo, 'fee_total' => $feeTotal, 'status' => 'draf',
                'detail' => implode("\n", $detail)."\nHari hadir: {$att['days']} · Lembur disetujui: {$att['overtime_hours']} jam · Terlambat: {$att['late_minutes']} menit", 'is_active' => true,
            ]);
            if ($fees->isNotEmpty()) {
                DB::table('e_doctor_fees')->whereIn('id', $fees->pluck('id'))->update(['payslip_id' => $slip->id]);
            }
            $created++;
        }

        return $created;
    }

    /** PT-8: slip Draf boleh dihitung ulang (absen/cuti terlambat masuk). Slip yang sudah diajukan/dibayar tidak berubah. */
    public static function recalc(string $period): int
    {
        self::check($period);
        DB::transaction(function () use ($period) {
            $drafts = DB::table('e_payslips')->where('period', $period)->where(fn ($w) => $w->where('status', 'draf')->orWhereNull('status'))->pluck('id');
            DB::table('e_doctor_fees')->whereIn('payslip_id', $drafts)->update(['payslip_id' => null]);
            DB::table('e_payslips')->whereIn('id', $drafts)->delete();
        });

        return self::run($period);
    }

    public static function submit(string $period, User $by): int
    {
        return DB::table('e_payslips')->where('period', $period)->where(fn ($w) => $w->where('status', 'draf')->orWhereNull('status'))
            ->update(['status' => 'menunggu', 'submitted_by' => (string) $by->id, 'reject_reason' => null, 'updated_at' => now()]);
    }

    public static function decide(string $period, User $by, bool $approve, ?string $reason = null): int
    {
        $q = DB::table('e_payslips')->where('period', $period)->where('status', 'menunggu');
        abort_if((clone $q)->where('submitted_by', (string) $by->id)->exists(), 403, 'Anda tidak dapat menyetujui pengajuan Anda sendiri.');
        if (! $approve && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan penolakan.']);
        }

        return $q->update($approve ? ['status' => 'disetujui', 'approved_by' => (string) $by->id, 'updated_at' => now()]
            : ['status' => 'draf', 'reject_reason' => trim((string) $reason), 'updated_at' => now()]);
    }

    /** Finance mentransfer lalu menandai Dibayar; jurnal gaji dibuat di sini (cash basis, K5). */
    public static function pay(string $period, User $by, ?string $bankAccountId, string $date): int
    {
        $slips = Entity::for('payslips')->newQuery()->where('period', $period)->whereIn('status', ['menunggu', 'disetujui', 'draf'])->get();
        if ($slips->isEmpty() || $slips->contains(fn ($s) => $s->status !== 'disetujui')) {
            throw ValidationException::withMessages(['period' => 'Gaji periode ini belum disetujui Finance.']);
        }
        $coa = AutoJournal::ensureCoa();
        $names = DB::table('e_employees')->pluck('name', 'id');
        DB::transaction(function () use ($slips, $coa, $names, $period, $bankAccountId, $date) {
            foreach ($slips as $s) {
                $no = "PAY-$period-{$s->id}";
                if (! AutoJournal::has("$no-NET")) {
                    $who = $names[$s->employee_id] ?? '';
                    $fee = (float) $s->fee_total;
                    AutoJournal::post("$no-FEE", $date, "Fee nakes via gaji $period · $who", $coa['5300'], $coa['1102'], $fee);
                    AutoJournal::post("$no-NET", $date, "Gaji $period · $who", $coa['5200'], $coa['1102'], (float) $s->net - $fee);
                    AutoJournal::post("$no-PPH", $date, "PPh 21 gaji $period · $who", $coa['5200'], $coa['2102'], (float) $s->pph21);
                    AutoJournal::post("$no-BPJS", $date, "BPJS pegawai $period · $who", $coa['5200'], $coa['2103'], (float) $s->bpjs);
                    AutoJournal::post("$no-BPJSCO", $date, "BPJS perusahaan $period · $who", $coa['5210'], $coa['2103'], (float) $s->bpjs_company);
                }
                $s->update(['status' => 'dibayar', 'paid_at' => $date, 'bank_account_id' => $bankAccountId]);
                DB::table('e_doctor_fees')->where('payslip_id', $s->id)->where('status', 'unpaid')->update(['status' => 'paid', 'updated_at' => now()]);
            }
        });

        return $slips->count();
    }

    /** Hari hadir, jam lembur yang disetujui (PT-5), dan menit terlambat (shift harian bila ada). */
    public static function attendance($emp, $shift, string $period): array
    {
        $out = ['days' => 0, 'overtime_hours' => 0.0, 'late_minutes' => 0];
        if (! $emp->user_id) {
            return $out;
        }
        $shifts = Entity::for('shifts')->newQuery()->get()->keyBy('id');
        $logs = Entity::for('attendance_logs')->newQuery()->where('user_id', (string) $emp->user_id)->where('work_date', 'like', "$period%")->get()->unique('work_date');
        foreach ($logs as $l) {
            $out['days']++;
            $s = $shifts[HrService::shiftIdOn($emp, (string) $l->work_date)] ?? $shift;
            $in = HrService::minutes($l->check_in);
            $start = $s ? HrService::minutes($s->start_time) : null;
            if ($start !== null && $in !== null && $in > $start) {
                $out['late_minutes'] += $in - $start;
            }
        }
        $out['overtime_hours'] = round((float) DB::table('overtimes')->where('employee_id', $emp->id)->where('status', 'disetujui')->where('work_date', 'like', "$period%")->sum('hours'), 2);

        return $out;
    }
}
