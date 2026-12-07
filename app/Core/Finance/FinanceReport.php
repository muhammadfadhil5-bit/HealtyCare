<?php

namespace App\Core\Finance;

use Illuminate\Support\Facades\DB;

class FinanceReport
{
    /** $outlet: null = gabungan, 'pusat' = jurnal tanpa outlet, selain itu id outlet. */
    private static function scope($q, ?string $outlet)
    {
        return $q->when($outlet === 'pusat', fn ($w) => $w->whereNull('outlet_id'))
            ->when($outlet && $outlet !== 'pusat', fn ($w) => $w->where('outlet_id', $outlet));
    }

    /** Saldo per akun pada rentang tanggal. Sisi normal: aset & beban = debit; lainnya = kredit. Hanya jurnal yang sudah diposting. */
    public static function balances(?string $from, ?string $to, ?string $outlet = null): array
    {
        $q = fn () => self::scope(DB::table('e_journals')->where('is_active', true)->where(fn ($w) => $w->whereNull('status')->orWhere('status', 'posted'))
            ->when($from, fn ($w) => $w->where('date', '>=', $from))->when($to, fn ($w) => $w->where('date', '<=', $to)), $outlet);
        $debit = $q()->groupBy('debit_account_id')->selectRaw('debit_account_id as a, sum(amount) s')->pluck('s', 'a');
        $credit = $q()->groupBy('credit_account_id')->selectRaw('credit_account_id as a, sum(amount) s')->pluck('s', 'a');

        $rows = [];
        foreach (DB::table('e_accounts')->orderBy('code')->get() as $acc) {
            $d = (float) ($debit[$acc->id] ?? 0);
            $c = (float) ($credit[$acc->id] ?? 0);
            if ($d == 0.0 && $c == 0.0) {
                continue;
            }
            $normalDebit = in_array($acc->type, ['asset', 'expense'], true);
            $rows[] = ['code' => $acc->code, 'name' => $acc->name, 'type' => $acc->type, 'debit' => $d, 'credit' => $c, 'balance' => round($normalDebit ? $d - $c : $c - $d, 2)];
        }

        return $rows;
    }

    public static function statements(?string $from, ?string $to, ?string $outlet = null): array
    {
        $rows = collect(self::balances($from, $to, $outlet));
        $sum = fn ($t) => round($rows->where('type', $t)->sum('balance'), 2);
        $rev = $sum('revenue');
        $exp = $sum('expense');

        return [
            'rows' => $rows,
            'debit_total' => round($rows->sum('debit'), 2), 'credit_total' => round($rows->sum('credit'), 2),
            'revenue' => $rev, 'expense' => $exp, 'net_income' => round($rev - $exp, 2),
            'assets' => $sum('asset'), 'liabilities' => $sum('liability'), 'equity' => $sum('equity'),
        ];
    }

    /** Laba rugi per outlet: satu kolom per outlet, Pusat (jurnal tanpa outlet), dan Gabungan. */
    public static function profitByOutlet(?string $from, ?string $to): array
    {
        $cols = [];
        foreach (DB::table('outlets')->orderBy('name')->get(['id', 'name']) as $o) {
            $cols[] = ['label' => $o->name] + self::statements($from, $to, $o->id);
        }
        $cols[] = ['label' => 'Pusat'] + self::statements($from, $to, 'pusat');
        $cols[] = ['label' => 'Gabungan'] + self::statements($from, $to);

        return $cols;
    }

    /** Arus kas dari mutasi akun Kas dan Bank: masuk (debit) dan keluar (kredit), dikelompokkan per akun lawan. */
    public static function cashFlow(?string $from, ?string $to, ?string $outlet = null): array
    {
        $coa = AutoJournal::ensureCoa();
        $cash = [$coa['1101'], $coa['1102']];
        $names = DB::table('e_accounts')->pluck('name', 'id');
        $base = fn () => self::scope(DB::table('e_journals')->where('is_active', true)->where('status', 'posted')
            ->when($from, fn ($w) => $w->where('date', '>=', $from))->when($to, fn ($w) => $w->where('date', '<=', $to)), $outlet);
        $in = $base()->whereIn('debit_account_id', $cash)->whereNotIn('credit_account_id', $cash)->groupBy('credit_account_id')->selectRaw('credit_account_id a, sum(amount) s')->pluck('s', 'a');
        $out = $base()->whereIn('credit_account_id', $cash)->whereNotIn('debit_account_id', $cash)->groupBy('debit_account_id')->selectRaw('debit_account_id a, sum(amount) s')->pluck('s', 'a');
        $map = fn ($c) => $c->map(fn ($s, $a) => ['name' => $names[$a] ?? $a, 'amount' => round((float) $s, 2)])->values()->sortByDesc('amount')->values()->all();
        $opening = $from ? self::cashBalance(null, now()->parse($from)->subDay()->toDateString(), $outlet) : 0.0;

        return ['in' => $map($in), 'out' => $map($out), 'in_total' => round($in->sum(), 2), 'out_total' => round($out->sum(), 2),
            'opening' => $opening, 'closing' => round($opening + $in->sum() - $out->sum(), 2)];
    }

    public static function cashBalance(?string $from, ?string $to, ?string $outlet = null): float
    {
        $rows = collect(self::balances($from, $to, $outlet));

        return round((float) $rows->whereIn('code', ['1101', '1102'])->sum('balance'), 2);
    }

    public static function accountBalance(string $code, ?string $to = null): float
    {
        return round((float) (collect(self::balances(null, $to))->firstWhere('code', $code)['balance'] ?? 0), 2);
    }
}
