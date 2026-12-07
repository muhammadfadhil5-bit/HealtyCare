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
                return;
            }
            DB::table('sync_outbox')->insert([
                'entity' => $model->getTable(),
                'entity_id' => (string) $model->getKey(),
                'version' => $model->version,
                'payload' => json_encode($model->getAttributes()),
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
