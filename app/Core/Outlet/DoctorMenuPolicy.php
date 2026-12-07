<?php

namespace App\Core\Outlet;

use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu-satunya penentu menu/akses poli khusus (Spec Halaman Dokter + C30):
 *  - Menu umum dokter (Antrian Saya, Pemeriksaan) selalu untuk semua dokter.
 *  - Menu poli khusus untuk dokter tampil hanya bila (1) dokter punya jadwal praktik di poli itu HARI INI di outlet ini
 *    dan (2) layanan poli itu aktif di outlet. Role lain tetap mengikuti izin role.
 *  - Outlet tanpa layanan poli: menu tidak tampil untuk siapa pun.
 * Sidebar (MenuBuilder) dan penjaga rute (middleware poli) sama-sama membaca kelas ini.
 */
class DoctorMenuPolicy
{
    /** Modul poli khusus → kode poli di jadwal praktik. */
    public const POLI_MODULES = ['Dental' => 'gigi', 'Kia' => 'kia', 'Aesthetic' => 'kecantikan', 'Emergency' => 'igd'];

    private array $cache = [];

    public function __construct(private ModuleResolver $modules) {}

    public function isPoliModule(string $module): bool
    {
        return isset(self::POLI_MODULES[$module]);
    }

    /** Boleh melihat/membuka modul ini sekarang? Modul non-poli selalu true (izinnya diatur role). */
    public function allows(?User $user, string $module): bool
    {
        if (! $this->isPoliModule($module)) {
            return true;
        }
        if (! $user || ! $this->modules->isEnabled($module)) {
            return false;
        }
        if ($user->role !== 'doctor') {
            return true;
        }

        return in_array(self::POLI_MODULES[$module], $this->polisToday($user), true);
    }

    /** Kode poli yang ada di jadwal praktik dokter ini hari ini (per hari, bukan per jam). */
    public function polisToday(User $user): array
    {
        $key = $user->id.'|'.today()->toDateString();

        return $this->cache[$key] ??= Entity::for('doctor_schedules')->newQuery()
            ->where('outlet_id', CurrentOutlet::id())->where('doctor_id', $user->id)
            ->where('weekday', (string) today()->dayOfWeekIso)->where('is_active', true)
            ->pluck('poli')->unique()->values()->all();
    }

    /** Catat percobaan membuka menu poli yang tidak diizinkan (C37). */
    public static function logDenied(?User $user, string $module, string $url): void
    {
        DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'actor_sync_uuid' => $user?->sync_uuid, 'user_id' => $user?->id,
            'outlet_id' => CurrentOutlet::id(), 'entity' => 'menu', 'entity_id' => $module, 'action' => 'menu_access_denied',
            'changes' => json_encode(['url' => $url, 'role' => $user?->role], JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
