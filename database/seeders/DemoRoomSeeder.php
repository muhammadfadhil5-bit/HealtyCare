<?php

namespace Database\Seeders;

use App\Models\Entity;
use App\Models\Outlet;
use Illuminate\Database\Seeder;

/** Kamar rawat inap demo per kelas (dipakai disposisi Rawat Inap IGD). Aman dijalankan ulang. */
class DemoRoomSeeder extends Seeder
{
    public const ROOMS = [
        ['VIP-01', 'VIP Melati 1', 'vip', 750000, 'AC, TV, kamar mandi dalam, sofa penunggu'],
        ['VIP-02', 'VIP Melati 2', 'vip', 750000, 'AC, TV, kamar mandi dalam, sofa penunggu'],
        ['K1-01', 'Kelas 1 Mawar 1', 'kelas1', 450000, 'AC, TV, kamar mandi dalam'],
        ['K1-02', 'Kelas 1 Mawar 2', 'kelas1', 450000, 'AC, TV, kamar mandi dalam'],
        ['K2-01', 'Kelas 2 Anggrek 1', 'kelas2', 300000, 'AC, 2 tempat tidur'],
        ['K2-02', 'Kelas 2 Anggrek 2', 'kelas2', 300000, 'AC, 2 tempat tidur'],
        ['K3-01', 'Kelas 3 Kenanga 1', 'kelas3', 175000, 'Kipas angin, 4 tempat tidur'],
        ['K3-02', 'Kelas 3 Kenanga 2', 'kelas3', 175000, 'Kipas angin, 4 tempat tidur'],
    ];

    /** Nominal deposit, maksimal penunggu, dan biaya penunggu per malam per kelas (contoh, bisa diubah di Denah Kamar). */
    public const CLASSES = [
        'vip' => ['VIP', 3000000, 2, 50000], 'kelas1' => ['Kelas 1', 2000000, 1, 35000],
        'kelas2' => ['Kelas 2', 1000000, 1, 25000], 'kelas3' => ['Kelas 3', 500000, 1, 0],
    ];

    public function run(): void
    {
        foreach (Outlet::all() as $outlet) {
            foreach (self::CLASSES as $code => [$name, $deposit, $max, $fee]) {
                \App\Models\RoomClass::firstOrCreate(['outlet_id' => $outlet->id, 'code' => $code], ['name' => $name, 'deposit' => $deposit, 'max_escorts' => $max, 'escort_fee' => $fee]);
            }
            foreach (self::ROOMS as [$code, $name, $class, $rate, $facilities]) {
                Entity::for('rooms')->newQuery()->firstOrCreate(['outlet_id' => $outlet->id, 'code' => $code],
                    ['name' => $name, 'class' => $class, 'rate_per_night' => $rate, 'facilities' => $facilities, 'status' => 'available', 'is_active' => true]);
            }
        }
    }
}
