<?php

namespace App\Console\Commands;

use App\Core\Finance\AutoJournal;
use Illuminate\Console\Command;

class Depreciate extends Command
{
    protected $signature = 'erp:depreciate {period : YYYY-MM}';
    protected $description = 'Jurnal penyusutan aset tetap (garis lurus) untuk satu periode';

    public function handle(): int
    {
        $this->info(AutoJournal::depreciate($this->argument('period')).' aset disusutkan.');

        return self::SUCCESS;
    }
}
