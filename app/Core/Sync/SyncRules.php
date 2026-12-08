<?php

namespace App\Core\Sync;

/** Spec Sinkronisasi §5/§8: prioritas, aturan konflik, induk, dan kolom tanggal per tabel. */
class SyncRules
{
    public static function for(string $table): array
    {
        $rule = config("sync.tables.$table");
        if ($rule === null && str_starts_with($table, 'e_') && ($spec = config('entities.'.substr($table, 2)))) {
            $rule = [
                'priority' => $spec['priority'] ?? 3,
                'conflict' => $spec['conflict'] ?? (($spec['down'] ?? false) && ! ($spec['up'] ?? false) ? 'cloud' : 'owner'),
                'parents' => $spec['parents'] ?? [],
            ];
        }

        return ($rule ?? []) + ['priority' => 3, 'conflict' => 'owner', 'parents' => [], 'date' => null];
    }

    public static function priority(string $table): int
    {
        return (int) self::for($table)['priority'];
    }

    /** "tabel:id" induk pertama yang terisi di payload (dipakai outbox lokal untuk urutan kirim). */
    public static function dependsOn(string $table, array $payload): ?string
    {
        foreach (self::for($table)['parents'] as $col => $parent) {
            if (! empty($payload[$col])) {
                return $parent.':'.$payload[$col];
            }
        }

        return null;
    }

    /** Tabel yang perubahannya dari outlet wajib ditolak karena dikelola pusat. */
    public static function cloudOwned(string $table): bool
    {
        return self::for($table)['conflict'] === 'cloud';
    }
}
