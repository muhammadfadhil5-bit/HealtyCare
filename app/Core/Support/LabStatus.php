<?php

namespace App\Core\Support;

/** Status order penunjang (Spec Laboratorium dan Radiologi bagian 7). */
final class LabStatus
{
    public const LAB = [
        'awaiting_payment' => 'Menunggu bayar', 'awaiting_sample' => 'Menunggu sampel', 'sampled' => 'Sampel diambil',
        'resulted' => 'Hasil masuk', 'validated' => 'Divalidasi', 'cancelled' => 'Dibatalkan',
    ];

    public const RAD = [
        'awaiting_payment' => 'Menunggu bayar', 'awaiting_exam' => 'Menunggu pemeriksaan', 'scheduled' => 'Dijadwalkan', 'in_exam' => 'Diperiksa',
        'awaiting_reading' => 'Menunggu bacaan', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan',
    ];

    public const FLAGS = ['normal' => 'Normal', 'tinggi' => 'Tinggi', 'rendah' => 'Rendah', 'kritis' => 'Kritis'];
}
