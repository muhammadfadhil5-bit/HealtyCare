<?php

namespace App\Core\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Catat riwayat perubahan (nilai lama -> baru) ke audit_logs. */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($m) => self::audit($m, 'created', $m->getAttributes()));
        static::updated(function ($m) {
            $changes = [];
            foreach ($m->getChanges() as $k => $new) {
                if (in_array($k, ['updated_at', 'version'], true)) {
                    continue;
                }
                $changes[$k] = ['old' => $m->getOriginal($k), 'new' => $new];
            }
            if ($changes) {
                self::audit($m, 'updated', $changes);
            }
        });
    }

    private static function audit($m, string $action, array $changes): void
    {
        $actor = auth()->user();
        $row = [
            'sync_uuid' => (string) Str::uuid(),
            'actor_sync_uuid' => $actor?->sync_uuid,
            'user_id' => auth()->id(),
            'outlet_id' => $m->outlet_id ?? auth()->user()?->outlet_id,
            'entity' => $m->getTable(),
            'entity_id' => (string) $m->getKey(),
            'action' => $action,
            'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ];
        DB::table('audit_logs')->insert($row);
        if (config('erp.mode') === 'local' && $row['outlet_id']) {
            \App\Core\Sync\Outbox::add('audit_logs', $row['sync_uuid'], 1, $row);
        }
    }
}
