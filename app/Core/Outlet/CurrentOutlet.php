<?php

namespace App\Core\Outlet;

use App\Models\Outlet;
use Illuminate\Support\Facades\DB;

class CurrentOutlet
{
    public static function get(): Outlet
    {
        return Outlet::current() ?? abort(409, 'Server ini belum diaktivasi sebagai outlet.');
    }

    public static function id(): string
    {
        return self::get()->id;
    }

    /** Poli yang tersedia di outlet ini. */
    public static function polis(): array
    {
        $services = self::get()->services ?? [];
        $out = [];
        foreach (config('erp.polis') as $k => $p) {
            if ($p['hidden'] ?? false) {
                continue;
            }
            if ($p['service'] === null ? in_array('rawat_jalan', $services, true) : in_array($p['service'], $services, true)) {
                $out[$k] = $p['label'];
            }
        }

        return $out;
    }

    /** Penghitung berurutan yang aman terhadap akses bersamaan. */
    public static function next(string $key): int
    {
        return DB::transaction(function () use ($key) {
            $row = DB::table('counters')->where('key', $key)->lockForUpdate()->first();
            if (! $row) {
                DB::table('counters')->insert(['key' => $key, 'value' => 1]);

                return 1;
            }
            DB::table('counters')->where('key', $key)->update(['value' => $row->value + 1]);

            return $row->value + 1;
        });
    }
}
