<?php

namespace App\Core\Sync;

use Illuminate\Support\Facades\DB;

/**
 * Tempel ke model yang harus disinkronkan.
 * Di mode local: tiap simpan -> version naik dan masuk ke sync_outbox.
 * Di mode cloud: hanya menaikkan version.
 */
trait Syncable
{
    public static function bootSyncable(): void
    {
        static::saving(function ($model) {
            $model->version = ((int) $model->version) + 1;
        });

        static::saved(function ($model) {
            if (config('erp.mode') !== 'local') {
                // Spec Sinkronisasi §7: perubahan data turun dicatat di change_log dan didorong ke outlet.
                if (in_array($model->getTable(), DownTables::all(), true)) {
                    ChangeLog::record($model->getTable(), (string) $model->getKey());
                }

                return;
            }
            Outbox::add($model->getTable(), (string) $model->getKey(), (int) $model->version, $model->getAttributes());
        });
    }
}
