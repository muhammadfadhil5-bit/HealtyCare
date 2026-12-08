<?php

namespace App\Core\Sync;

use App\Models\Outlet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Spec Sinkronisasi §4.3: satu fungsi untuk semua nomor dokumen.
 * Format JENIS-KODEOUTLET-YYMM-NNNN (mis. KW-K1-2612-0001). Dokumen yang dibuat di cloud memakai kode PST (PT-3).
 * Penghitung per (jenis, outlet, bulan) di `counters`; bila tabel diberikan, penghitung tidak pernah di bawah nomor
 * tertinggi yang sudah ada (pemulihan server §15: lanjut dari nomor tertinggi yang ditarik dari cloud).
 */
class DocNumber
{
    public const CLOUD_CODE = 'PST';

    public static function code(?string $outletId = null): string
    {
        if (config('erp.mode') !== 'local') {
            return self::CLOUD_CODE;
        }
        $outlet = $outletId ? Outlet::find($outletId) : Outlet::current();

        return strtoupper((string) ($outlet?->code ?: 'OUT'));
    }

    public static function prefix(string $type, string $code, $at = null): string
    {
        return strtoupper($type).'-'.$code.'-'.($at ? Carbon::parse($at) : now())->format('ym').'-';
    }

    public static function next(string $type, ?string $outletId = null, ?string $table = null, ?string $column = null, $at = null): string
    {
        $prefix = self::prefix($type, self::code($outletId), $at);

        return DB::transaction(function () use ($prefix, $table, $column) {
            $key = 'doc:'.$prefix;
            $row = DB::table('counters')->where('key', $key)->lockForUpdate()->first();
            $n = ((int) ($row->value ?? 0)) + 1;
            if ($table && $column) {
                $n = max($n, self::highest($table, $column, $prefix) + 1);
            }
            $row ? DB::table('counters')->where('key', $key)->update(['value' => $n]) : DB::table('counters')->insert(['key' => $key, 'value' => $n]);

            return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        });
    }

    /** Nomor urut tertinggi yang sudah dipakai untuk awalan ini di tabel. */
    public static function highest(string $table, string $column, string $prefix): int
    {
        $max = 0;
        foreach (DB::table($table)->where($column, 'like', $prefix.'%')->pluck($column) as $no) {
            $max = max($max, (int) substr((string) $no, strlen($prefix)));
        }

        return $max;
    }
}
