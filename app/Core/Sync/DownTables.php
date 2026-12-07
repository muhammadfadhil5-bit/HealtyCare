<?php

namespace App\Core\Sync;

/** Tabel master yang dibuat di cloud lalu ditarik outlet. */
class DownTables
{
    public static function all(): array
    {
        $tables = ['tariffs', 'bookings', 'users', 'password_reset_audits'];
        foreach (config('entities') as $key => $spec) {
            if ($spec['down'] ?? false) {
                $tables[] = "e_$key";
            }
        }

        return $tables;
    }
}
