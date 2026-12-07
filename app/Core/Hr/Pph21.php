<?php

namespace App\Core\Hr;

/**
 * PPh 21 bulanan, PERKIRAAN: penghasilan bruto bulanan disetahunkan, dikurangi biaya jabatan (5%, maks Rp6 jt/thn) dan PTKP,
 * lalu tarif progresif Pasal 17 dibagi 12. Tidak memakai tabel TER (PMK 168/2023) dan tidak memasukkan iuran pensiun/THR/bonus tahunan.
 * Gunakan sebagai estimasi; angka final harus divalidasi akuntan/konsultan pajak.
 */
class Pph21
{
    public const PTKP = ['TK0' => 54_000_000, 'K0' => 58_500_000, 'K1' => 63_000_000, 'K2' => 67_500_000, 'K3' => 72_000_000];

    public static function monthly(float $monthlyGross, string $ptkpStatus = 'TK0'): float
    {
        $annual = $monthlyGross * 12;
        $jabatan = min($annual * 0.05, 6_000_000);
        $pkp = max(0, $annual - $jabatan - (self::PTKP[$ptkpStatus] ?? self::PTKP['TK0']));
        $pkp = floor($pkp / 1000) * 1000;

        $tax = 0.0;
        $prev = 0;
        foreach ([[60_000_000, 0.05], [250_000_000, 0.15], [500_000_000, 0.25], [5_000_000_000, 0.30], [PHP_INT_MAX, 0.35]] as [$cap, $rate]) {
            if ($pkp > $prev) {
                $tax += (min($pkp, $cap) - $prev) * $rate;
            }
            $prev = $cap;
        }

        return round($tax / 12, 2);
    }
}
