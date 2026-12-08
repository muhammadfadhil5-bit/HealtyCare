<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class Backup extends Command
{
    protected $signature = 'erp:backup {--keep=14 : hari penyimpanan}';
    protected $description = 'Cadangkan database (sqlite: salin file; mysql: mysqldump) ke storage/app/backups';

    public function handle(): int
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        $stamp = now()->format('Ymd-His');
        $conn = config('database.default');
        $cfg = config("database.connections.$conn");

        if (($cfg['driver'] ?? '') === 'sqlite') {
            $src = $cfg['database'];
            if (! is_file($src)) {
                $this->error('File database sqlite tidak ditemukan.');
                return self::FAILURE;
            }
            $dest = "$dir/erp-$stamp.sqlite";
            File::copy($src, $dest);
        } elseif (in_array($cfg['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            $dest = "$dir/erp-$stamp.sql";
            $cmd = ['mysqldump', '--single-transaction', '-h', $cfg['host'], '-P', (string) $cfg['port'], '-u', $cfg['username'], $cfg['database'], '--result-file='.$dest];
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['MYSQL_PWD' => (string) $cfg['password'], 'PATH' => getenv('PATH')]);
            if (! is_resource($p)) {
                $this->error('mysqldump tidak dapat dijalankan.');
                return self::FAILURE;
            }
            $err = stream_get_contents($pipes[2]);
            if (proc_close($p) !== 0) {
                $this->error('mysqldump gagal: '.trim($err));
                return self::FAILURE;
            }
        } else {
            $this->error('Driver database tidak didukung untuk backup otomatis.');
            return self::FAILURE;
        }

        // Rotasi: hanya berkas cadangan yang dibuat perintah ini yang dihapus, bukan data bisnis.
        foreach (File::files($dir) as $f) {
            if (preg_match('/^erp-\d{8}-\d{6}\./', $f->getFilename()) && $f->getMTime() < now()->subDays((int) $this->option('keep'))->getTimestamp()) {
                File::delete($f->getPathname());
            }
        }
        \Illuminate\Support\Facades\DB::table('counters')->updateOrInsert(['key' => 'backup:last'], ['value' => now()->timestamp]); // Spec Sinkronisasi §14: backup terakhir
        $this->info("Cadangan tersimpan: $dest");

        return self::SUCCESS;
    }
}
