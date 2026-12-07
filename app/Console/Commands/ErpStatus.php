<?php

namespace App\Console\Commands;

use App\Core\Outlet\ModuleResolver;
use App\Models\Outlet;
use Illuminate\Console\Command;

class ErpStatus extends Command
{
    protected $signature = 'erp:status';
    protected $description = 'Tampilkan mode, outlet, dan modul aktif';

    public function handle(ModuleResolver $m): int
    {
        $this->line('Mode   : '.config('erp.mode'));
        $o = Outlet::current();
        $this->line('Outlet : '.($o ? "{$o->name} ({$o->classification})" : '-'));
        $this->line('Modul  : '.implode(', ', $m->enabled()));
        return self::SUCCESS;
    }
}
