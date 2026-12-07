<?php

namespace App\Console\Commands;

use App\Core\Finance\AutoJournal;
use Illuminate\Console\Command;

class AutoJournalCommand extends Command
{
    protected $signature = 'erp:auto-journal';
    protected $description = 'Buat jurnal otomatis dari pembayaran, POS, dan biaya yang belum dijurnal (cloud)';

    public function handle(): int
    {
        $n = AutoJournal::run();
        $this->info('Jurnal baru: '.json_encode($n));

        return self::SUCCESS;
    }
}
