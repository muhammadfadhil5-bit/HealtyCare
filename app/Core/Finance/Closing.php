<?php

namespace App\Core\Finance;

use Illuminate\Support\Facades\DB;

/** Tutup buku per bulan (Spec Keuangan bagian 14). */
class Closing
{
    public static function isClosed(string $period): bool
    {
        return DB::table('finance_periods')->where('period', $period)->where('status', 'closed')->exists();
    }

    public static function monthName(string $period): string
    {
        return \Illuminate\Support\Carbon::parse($period.'-01')->translatedFormat('F Y');
    }
}
