<?php

namespace App\Core\Outlet;

class ServiceCatalog
{
    public static function all(): array
    {
        return config('erp.services');
    }

    public static function forKind(string $kind): array
    {
        return array_filter(self::all(), fn ($s) => in_array($kind, $s['kind'], true));
    }

    /** Validasi pilihan layanan. Mengembalikan daftar pesan error (kosong = valid). */
    public static function validate(string $classification, array $services): array
    {
        $errors = [];
        $cfg = config('erp.classifications');
        if (! isset($cfg[$classification])) {
            return ['Klasifikasi tidak dikenal.'];
        }
        $kind = $cfg[$classification]['kind'];
        $all = self::all();

        if (count($services) === 0) {
            $errors[] = 'Pilih minimal satu layanan.';
        }

        foreach ($services as $s) {
            if (! isset($all[$s])) {
                $errors[] = "Layanan '{$s}' tidak dikenal.";
                continue;
            }
            if (! in_array($kind, $all[$s]['kind'], true)) {
                $errors[] = "{$all[$s]['label']} tidak tersedia untuk {$cfg[$classification]['label']}.";
            }
            foreach ($all[$s]['requires'] as $req) {
                if (! in_array($req, $services, true)) {
                    $errors[] = "{$all[$s]['label']} membutuhkan {$all[$req]['label']}.";
                }
            }
        }

        return $errors;
    }

    /** Modul yang dibawa oleh sekumpulan layanan. */
    public static function modulesFor(array $services): array
    {
        $mods = [];
        foreach ($services as $s) {
            foreach (config("erp.services.$s.modules", []) as $m) {
                $mods[] = $m;
            }
        }

        return array_values(array_unique($mods));
    }
}
