<?php

namespace App\Listeners;

use App\Core\Sync\SyncGateway;
use App\Models\Outlet;
use Laravel\Reverb\Events\MessageReceived;
use Laravel\Reverb\Protocols\Pusher\Contracts\ChannelManager;

/**
 * Spec Sinkronisasi §3/§6: data naik lewat WebSocket. Outlet mengirim client event `client-sync.push`
 * di channel privatnya; proses Reverb menerapkan lewat SyncGateway lalu membalas `sync.ack` ke koneksi itu saja.
 */
class ReverbSyncListener
{
    public function handle(MessageReceived $event): void
    {
        $msg = json_decode($event->message, true);
        if (! is_array($msg) || ! in_array($msg['event'] ?? '', ['client-sync.push', 'client-sync.hello'], true)) {
            return;
        }
        $channelName = (string) ($msg['channel'] ?? '');
        if (! preg_match('/^private-outlet\.([0-9a-f-]{36})$/i', $channelName, $m)) {
            return;
        }
        $connection = $event->connection;
        $channel = app(ChannelManager::class)->for($connection->app())->find($channelName);
        if (! $channel || ! $channel->subscribed($connection)) {
            return;   // hanya koneksi yang lolos otorisasi channel outlet itu
        }
        $outlet = Outlet::where('id', $m[1])->where('status', 'active')->whereNotNull('sync_key_hash')->first();
        if (! $outlet) {
            // §13: token dicabut → koneksi langsung diputus.
            $connection->send(json_encode(['event' => 'sync.revoked', 'channel' => $channelName, 'data' => json_encode(['message' => 'Server outlet tidak dikenali. Hubungi IT untuk token baru.'])]));
            $connection->disconnect();

            return;
        }
        $data = is_string($msg['data'] ?? null) ? json_decode($msg['data'], true) : ($msg['data'] ?? []);
        $stats = ($data['stats'] ?? []) + ['transport' => 'realtime'];
        if ($msg['event'] === 'client-sync.hello') {
            SyncGateway::recordState($outlet, $stats);
            $reply = ['ok' => true];
        } else {
            $reply = SyncGateway::receive($outlet, (array) ($data['records'] ?? []), $stats) + ['batch' => $data['batch'] ?? null];
        }
        $connection->send(json_encode(['event' => $msg['event'] === 'client-sync.hello' ? 'sync.welcome' : 'sync.ack', 'channel' => $channelName, 'data' => json_encode($reply)]));
    }
}
