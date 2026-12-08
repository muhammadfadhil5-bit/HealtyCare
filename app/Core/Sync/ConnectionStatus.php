<?php

namespace App\Core\Sync;

use App\Models\Outlet;
use App\Models\SyncOutbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ConnectionStatus
{
    public function forSidebar(): array
    {
        $outlet = config('erp.mode') === 'local' ? Outlet::current() : null;
        $pending = 0;
        try {
            if (config('erp.mode') === 'local') $pending = SyncOutbox::where('status', 'pending')->count();
        } catch (\Throwable) {
            // Database not initialized yet.
        }

        if (config('erp.mode') === 'cloud') {
            return ['online' => true, 'syncing' => false, 'pending' => 0];
        }
        if (! $outlet || ! config('erp.cloud_url') || ! $outlet->sync_key) {
            return ['online' => false, 'syncing' => false, 'pending' => $pending];
        }

        $cacheKey = 'erp.cloud-online.'.$outlet->id;
        try {
            $syncing = Cache::get('erp.syncing.'.$outlet->id, false);
        } catch (\Throwable) {
            $syncing = false;
        }
        try {
            $online = Cache::remember($cacheKey, now()->addSeconds(20), function () use ($outlet) {
                try {
                    return Http::withHeaders(['X-Outlet-Key' => $outlet->sync_key, 'X-App-Version' => config('erp.version')])
                        ->acceptJson()->timeout(2)->get(rtrim(config('erp.cloud_url'), '/').'/api/sync/ping')->successful();
                } catch (\Throwable) {
                    return false;
                }
            });
        } catch (\Throwable) {
            try {
                $online = Http::withHeaders(['X-Outlet-Key' => $outlet->sync_key, 'X-App-Version' => config('erp.version')])
                    ->acceptJson()->timeout(2)->get(rtrim(config('erp.cloud_url'), '/').'/api/sync/ping')->successful();
            } catch (\Throwable) {
                $online = false;
            }
        }

        // Spec Sinkronisasi §12: Online (realtime) = WebSocket tersambung; Online (berkala) = HTTP tiap 1 menit.
        try {
            $realtime = $online && Cache::get('erp.ws-connected.'.$outlet->id, false);
        } catch (\Throwable) {
            $realtime = false;
        }
        $mode = ! $online ? 'offline' : ($realtime ? 'realtime' : 'periodic');

        return ['online' => $online, 'syncing' => $syncing, 'pending' => $pending, 'mode' => $mode,
            'label' => ['realtime' => 'Online (realtime)', 'periodic' => 'Online (berkala)', 'offline' => 'Offline'][$mode]];
    }
}
