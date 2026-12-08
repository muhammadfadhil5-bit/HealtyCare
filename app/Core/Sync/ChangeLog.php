<?php

namespace App\Core\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Sinkronisasi §7: setiap perubahan data turun di cloud dicatat di change_log dengan cursor naik,
 * lalu didorong lewat Reverb ke channel privat outlet yang bersangkutan.
 */
class ChangeLog
{
    /** Catat satu perubahan. Outlet tujuan diambil dari kolom outlet_id baris itu (null = semua outlet). */
    public static function record(string $table, string $id, ?string $outletId = null, bool $broadcast = true): void
    {
        if (config('erp.mode') !== 'cloud' || ! Schema::hasTable('change_log')) {
            return;
        }
        $row = DB::table($table)->where($table === 'password_reset_audits' ? 'uuid' : 'id', $id)->first();
        $targets = $outletId ? [$outletId] : [self::outletOf($table, $row)];
        if ($table === 'users' && $targets === [null]) {
            return;   // akun manajemen tidak turun ke outlet
        }
        $cursor = 0;
        foreach (array_unique($targets) as $target) {
            self::insert($table, $id, $target, (string) ($row->updated_at ?? $row->created_at ?? now()).'#'.($row->version ?? ''));
            $cursor = (int) DB::table('change_log')->max('id');
            if ($broadcast) {
                self::push($target, $cursor);
            }
        }
    }

    /** Indeks unik tidak menyaring NULL, jadi dobel dicek di sini. */
    private static function insert(string $table, string $id, ?string $outletId, string $at): int
    {
        $exists = DB::table('change_log')->where('table_name', $table)->where('row_id', $id)->where('row_updated_at', $at)
            ->when($outletId, fn ($q) => $q->where('outlet_id', $outletId), fn ($q) => $q->whereNull('outlet_id'))->exists();

        return $exists ? 0 : DB::table('change_log')->insertOrIgnore(['table_name' => $table, 'row_id' => $id, 'outlet_id' => $outletId, 'row_updated_at' => $at, 'created_at' => now()]);
    }

    private static function outletOf(string $table, ?object $row): ?string
    {
        if (! $row) {
            return null;
        }
        if ($table === 'users') {
            return ($row->account_type ?? null) === 'OUTLET' ? ($row->outlet_id ?? null) : null;
        }
        if ($table === 'password_reset_audits') {
            $u = DB::table('users')->where('id', $row->user_id ?? 0)->first();

            return ($u->account_type ?? null) === 'OUTLET' ? $u->outlet_id : null;
        }

        return $row->outlet_id ?? null;
    }

    /** Dorong pemberitahuan ke outlet (Reverb). Gagal kirim tidak masalah: outlet menarik lewat cursor. */
    public static function push(?string $outletId, int $cursor): void
    {
        try {
            $outlets = $outletId ? [$outletId] : DB::table('outlets')->where('status', 'active')->pluck('id')->all();
            foreach ($outlets as $o) {
                event(new \App\Events\OutletSync((string) $o, 'sync.change', ['cursor' => $cursor]));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Penangkap perubahan untuk tabel turun yang ditulis tanpa model (DB::table): dipanggil sebelum pull dan tiap menit.
     * Memakai watermark updated_at per tabel; dobel dicegah indeks unik (tabel, id, outlet, updated_at).
     */
    public static function capture(): int
    {
        if (config('erp.mode') !== 'cloud' || ! Schema::hasTable('change_log')) {
            return 0;
        }
        $n = 0;
        foreach (DownTables::all() as $table) {
            $col = ! Schema::hasTable($table) ? null : (Schema::hasColumn($table, 'updated_at') ? 'updated_at' : (Schema::hasColumn($table, 'created_at') ? 'created_at' : null));
            if (! $col) {
                continue;
            }
            $key = 'changelog:'.$table;
            $mark = DB::table('sync_marks')->where('key', $key)->value('value');
            $q = DB::table($table)->orderBy($col)->limit(2000);
            if ($mark) {
                $q->where($col, '>=', $mark);
            }
            $idCol = $table === 'password_reset_audits' ? 'uuid' : 'id';
            $last = $mark;
            foreach ($q->get() as $row) {
                $target = self::outletOf($table, $row);
                if ($table === 'users' && ! $target) {
                    $last = $row->{$col};
                    continue;
                }
                $n += self::insert($table, (string) $row->{$idCol}, $target, (string) $row->{$col}.'#'.($row->version ?? ''));
                $last = $row->{$col};
            }
            if ($last && $last !== $mark) {
                DB::table('sync_marks')->updateOrInsert(['key' => $key], ['value' => (string) $last]);
            }
        }
        if ($n) {
            self::push(null, (int) DB::table('change_log')->max('id'));
        }

        return $n;
    }

    /**
     * §7.4: halaman perubahan untuk outlet sejak cursor. Baris terkini diambil dari tabel sumber.
     *
     * @return array{cursor:int, more:bool, tables:array}
     */
    public static function page(string $outletId, int $cursor, ?int $limit = null): array
    {
        $limit ??= (int) config('sync.pull_page', 500);
        $logs = DB::table('change_log')->where('id', '>', $cursor)->where(fn ($w) => $w->whereNull('outlet_id')->orWhere('outlet_id', $outletId))
            ->orderBy('id')->limit($limit + 1)->get();
        $more = $logs->count() > $limit;
        $logs = $logs->take($limit);
        $tables = [];
        $seen = [];
        foreach ($logs as $l) {
            if (isset($seen[$l->table_name.':'.$l->row_id]) || ! Schema::hasTable($l->table_name)) {
                continue;
            }
            $seen[$l->table_name.':'.$l->row_id] = true;
            $row = DB::table($l->table_name)->where($l->table_name === 'password_reset_audits' ? 'uuid' : 'id', $l->row_id)->first();
            if (! $row) {
                continue;
            }
            $tables[$l->table_name][] = (array) $row;
        }

        return ['cursor' => (int) ($logs->last()->id ?? $cursor), 'more' => $more, 'tables' => $tables];
    }
}
