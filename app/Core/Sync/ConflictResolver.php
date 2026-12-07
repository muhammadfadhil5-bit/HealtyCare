<?php

namespace App\Core\Sync;

/**
 * Aturan konflik sederhana:
 *  - data transaksi (terjadi di outlet)  : lokal menang
 *  - data master (diatur manajemen)      : cloud menang
 */
class ConflictResolver
{
    public const MASTER = ['outlets', 'classifications', 'organizations', 'tariffs', 'drugs'];

    public static function winner(string $entity, int $localVersion, int $cloudVersion): string
    {
        if (in_array($entity, self::MASTER, true)) {
            return 'cloud';
        }

        return $localVersion >= $cloudVersion ? 'local' : 'cloud';
    }
}
