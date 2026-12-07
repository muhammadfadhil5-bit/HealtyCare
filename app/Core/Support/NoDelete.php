<?php

namespace App\Core\Support;

/** Kebijakan tanpa hapus: data tidak boleh dihapus user. Koreksi lewat void / transaksi pembalik. */
trait NoDelete
{
    public static function bootNoDelete(): void
    {
        static::deleting(function ($model) {
            throw new \LogicException(class_basename($model).' tidak boleh dihapus. Gunakan void/pembatalan dengan alasan.');
        });
    }
}
