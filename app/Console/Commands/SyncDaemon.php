<?php

namespace App\Console\Commands;

use App\Core\Sync\Outbox;
use App\Models\Outlet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use WebSocket\Client;

/**
 * Spec Sinkronisasi §3/§6.2/§12: klien WebSocket server lokal (dijalankan supervisor / Task Scheduler Windows).
 * Tersambung ke Reverb cloud lewat wss, bergabung ke channel privat outlet.{id}, mengirim outbox terus-menerus,
 * menerima ack per data dan pemberitahuan perubahan data turun. Putus → sambung ulang 5, 10, 20, 40, lalu 60 detik;
 * selama putus, erp:sync-push / erp:sync-pull (HTTP) tiap menit yang bekerja.
 */
class SyncDaemon extends Command
{
    protected $signature = 'erp:sync-daemon {--once : satu siklus sambung lalu berhenti (uji)}';

    protected $description = 'Klien WebSocket sinkronisasi realtime ke cloud (Reverb)';

    private Outlet $outlet;

    private string $channel;

    private ?array $inflight = null;   // batch yang menunggu ack

    public function handle(): int
    {
        $outlet = Outlet::current();
        $cloud = rtrim((string) config('erp.cloud_url'), '/');
        if (config('erp.mode') !== 'local' || ! $outlet || ! $cloud) {
            $this->warn('Bukan server lokal teraktivasi / ERP_CLOUD_URL kosong.');

            return self::SUCCESS;
        }
        $this->outlet = $outlet;
        $this->channel = 'private-outlet.'.$outlet->id;
        $backoff = config('sync.reconnect_backoff', [5, 10, 20, 40, 60]);
        $attempt = 0;
        while (true) {
            try {
                $this->session($cloud);
                $attempt = 0;
            } catch (\Throwable $e) {
                $this->warn('Koneksi realtime terputus. Sinkron berjalan setiap 1 menit. ('.$e->getMessage().')');
            }
            Cache::forget('erp.ws-connected.'.$outlet->id);
            if ($this->option('once') || Cache::pull('erp.ws-revoked.'.$outlet->id)) {
                return self::SUCCESS;
            }
            sleep($backoff[min($attempt++, count($backoff) - 1)]);
        }
    }

    private function wsUrl(string $cloud): string
    {
        $app = config('reverb.apps.apps.0');
        $host = config('erp.reverb_url') ?: preg_replace('#^http#', 'ws', $cloud);

        return rtrim($host, '/').'/app/'.$app['key'].'?protocol=7&client=healtycare&version=1.0';
    }

    private function session(string $cloud): void
    {
        $ws = new Client($this->wsUrl($cloud));
        $ws->setTimeout(1);
        $ws->connect();
        $socketId = null;
        $lastPull = 0;
        $lastHello = 0;
        while ($ws->isConnected()) {
            try {
                $msg = json_decode($ws->receive()->getContent(), true) ?: [];
            } catch (\WebSocket\Exception\ConnectionTimeoutException $e) {
                $msg = [];
            }
            $event = $msg['event'] ?? null;
            $data = is_string($msg['data'] ?? null) ? (json_decode($msg['data'], true) ?: []) : ($msg['data'] ?? []);

            if ($event === 'pusher:connection_established') {
                $socketId = $data['socket_id'];
                $auth = Http::withHeaders($this->headers())->acceptJson()->timeout(10)->post("$cloud/api/sync/ws-auth", ['socket_id' => $socketId, 'channel_name' => $this->channel]);
                if ($auth->status() === 401) {
                    Cache::put('erp.ws-revoked.'.$this->outlet->id, true, now()->addHour());
                    throw new \RuntimeException('Server outlet tidak dikenali. Hubungi IT untuk token baru.');
                }
                $ws->text(json_encode(['event' => 'pusher:subscribe', 'data' => ['channel' => $this->channel, 'auth' => $auth->json('auth')]]));
            } elseif ($event === 'pusher_internal:subscription_succeeded') {
                Cache::put('erp.ws-connected.'.$this->outlet->id, true, now()->addSeconds(90));
                Cache::put('erp.cloud-online.'.$this->outlet->id, true, now()->addSeconds(90));
                $this->info('Online (realtime).');
                $lastPull = 0;
            } elseif ($event === 'pusher:ping') {
                $ws->text(json_encode(['event' => 'pusher:pong', 'data' => (object) []]));
            } elseif ($event === 'sync.ack') {
                $n = Outbox::applyAcks($data['acks'] ?? [], $data['missing_seq'] ?? []);
                $this->inflight = null;
                if ($n['stuck']) {
                    $this->error("{$n['stuck']} data gagal dikirim. Lihat Monitoring Sinkronisasi.");
                }
            } elseif ($event === 'sync.change') {
                $lastPull = 0;   // ada perubahan turun → tarik sekarang
            } elseif ($event === 'sync.revoked') {
                Cache::put('erp.ws-revoked.'.$this->outlet->id, true, now()->addHour());
                $ws->disconnect();

                return;
            }

            if (! Cache::get('erp.ws-connected.'.$this->outlet->id)) {
                continue;
            }
            // Heartbeat + statistik antrean.
            if (time() - $lastHello >= 30) {
                Cache::put('erp.ws-connected.'.$this->outlet->id, true, now()->addSeconds(90));
                $this->clientEvent($ws, 'client-sync.hello', ['stats' => Outbox::stats() + ['app_version' => config('erp.version')]]);
                $lastHello = time();
            }
            // §6.3: ack tidak datang dalam 30 detik → kirim ulang (aman, cloud idempotent).
            if ($this->inflight && time() - $this->inflight['at'] > (int) config('sync.ack_timeout', 30)) {
                $this->inflight = null;
            }
            if (! $this->inflight) {
                $rows = Outbox::batch();
                if ($rows->isNotEmpty()) {
                    $batch = (string) \Illuminate\Support\Str::uuid();
                    $this->clientEvent($ws, 'client-sync.push', ['batch' => $batch, 'records' => $rows->map(fn ($r) => Outbox::message($r))->all(),
                        'stats' => Outbox::stats() + ['app_version' => config('erp.version')]]);
                    $this->inflight = ['id' => $batch, 'at' => time()];
                }
            }
            if (time() - $lastPull >= 60) {
                Artisan::call('erp:sync-pull');
                $lastPull = time();
            }
            if ($this->option('once') && ! $this->inflight && $lastPull) {
                $ws->disconnect();

                return;
            }
        }
    }

    private function clientEvent(Client $ws, string $event, array $data): void
    {
        $ws->text(json_encode(['event' => $event, 'channel' => $this->channel, 'data' => json_encode($data)]));
    }

    private function headers(): array
    {
        return ['X-Outlet-Key' => $this->outlet->sync_key, 'X-App-Version' => config('erp.version'), 'X-Sync-Transport' => 'realtime'];
    }
}
