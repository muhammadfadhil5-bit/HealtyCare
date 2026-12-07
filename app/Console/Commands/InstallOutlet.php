<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Models\Outlet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class InstallOutlet extends Command
{
    protected $signature = 'erp:install-outlet {token} {--cloud= : URL server cloud}';
    protected $description = 'Aktivasi server lokal sebagai outlet memakai token dari cloud';

    public function handle(): int
    {
        if (config('erp.mode') !== 'local') {
            $this->error('Perintah ini hanya untuk ERP_MODE=local.');
            return self::FAILURE;
        }
        if (Outlet::current()) {
            $this->error('Server ini sudah diaktivasi sebagai '.Outlet::current()->name.'.');
            return self::FAILURE;
        }

        $cloud = rtrim($this->option('cloud') ?: config('erp.cloud_url'), '/');
        if (! $cloud) {
            $this->error('Isi --cloud=URL atau ERP_CLOUD_URL di .env');
            return self::FAILURE;
        }

        $res = Http::acceptJson()->timeout(20)->post("$cloud/api/outlet/activate", [
            'token' => $this->argument('token'),
            'app_version' => config('app.version', '2.0.0'),
        ]);

        if (! $res->successful()) {
            $this->error('Aktivasi gagal: '.($res->json('message') ?? 'HTTP '.$res->status()));
            return self::FAILURE;
        }

        $d = $res->json();
        if (! empty($d['organization'])) {
            Organization::unguarded(fn () => Organization::updateOrCreate(['id' => $d['organization']['id']], $d['organization']));
        }
        Outlet::unguarded(fn () => Outlet::updateOrCreate(['id' => $d['outlet']['id']], $d['outlet'] + [
            'status' => 'active',
            'activated_at' => now(),
            'sync_key' => $d['sync_key'],
        ]));

        $this->info("Outlet '{$d['outlet']['name']}' aktif. Cloud: $cloud");
        $this->line('Simpan ERP_CLOUD_URL='.$cloud.' di .env agar sinkronisasi berjalan.');
        return self::SUCCESS;
    }
}
