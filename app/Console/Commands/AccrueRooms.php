<?php

namespace App\Console\Commands;

use App\Core\Billing\RoomChargeService;
use App\Models\Admission;
use Illuminate\Console\Command;

class AccrueRooms extends Command
{
    protected $signature = 'erp:accrue-rooms';
    protected $description = 'Tagihkan malam rawat inap yang sudah terlewati (jadwalkan harian)';

    public function handle(): int
    {
        $n = 0;
        foreach (Admission::where('status', 'admitted')->get() as $a) {
            try {
                // Alur baru (Spec Rawat Inap 10): per 24 jam sejak check-in; data lama tetap per tanggal.
                $n += $a->checked_in_at ? \App\Core\Inpatient\InpatientService::accrue($a) : RoomChargeService::accrue($a);
            } catch (\Throwable $e) {
                $this->warn("{$a->room_code}: ".$e->getMessage());
            }
        }
        $this->info("$n malam ditagihkan.");

        return self::SUCCESS;
    }
}
