<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Kasus IGD (Spec IGD & Observasi K18), satu per kunjungan IGD. */
class ErCase extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    public const STATUS = [
        'triage_waiting' => 'Menunggu triase', 'waiting_doctor' => 'Menunggu dokter', 'handled' => 'Ditangani', 'observation' => 'Observasi',
        'pulang' => 'Pulang', 'ranap' => 'Rawat inap', 'dirujuk' => 'Dirujuk', 'meninggal' => 'Meninggal', 'aps' => 'Pulang paksa',
        'done' => 'Selesai', 'done_ranap' => 'Selesai (dipindah ke rawat inap)',
    ];

    public const ACTIVE = ['triage_waiting', 'waiting_doctor', 'handled', 'observation'];

    public const CATEGORY = ['merah' => 'Merah', 'kuning' => 'Kuning', 'hijau' => 'Hijau'];

    public const ARRIVAL = ['sendiri' => 'Sendiri', 'keluarga' => 'Diantar keluarga', 'ambulans' => 'Ambulans', 'dirujuk' => 'Dirujuk', 'lainnya' => 'Lainnya'];

    /** Disposisi → status kunjungan IGD sesudahnya. */
    public const DISPOSITION = ['pulang' => 'Pulang', 'ranap' => 'Rawat Inap', 'dirujuk' => 'Rujuk ke RS', 'meninggal' => 'Meninggal', 'aps' => 'Pulang Paksa (APS)'];

    public const VITALS = ['td' => 'Tekanan darah', 'nadi' => 'Nadi', 'rr' => 'Napas', 'suhu' => 'Suhu', 'spo2' => 'SpO₂', 'gcs' => 'Kesadaran (GCS)'];

    /** Satuan & contoh isian tanda vital untuk form. */
    public const VITAL_HINTS = ['td' => ['mmHg', '120/80'], 'nadi' => ['x/mnt', '80'], 'rr' => ['x/mnt', '20'], 'suhu' => ['°C', '36,5'], 'spo2' => ['%', '98'], 'gcs' => ['E-V-M', '15']];

    protected $guarded = [];

    protected $casts = ['arrived_at' => 'datetime', 'triaged_at' => 'datetime', 'handled_at' => 'datetime', 'observation_started_at' => 'datetime',
        'disposed_at' => 'datetime', 'closed_at' => 'datetime', 'triage' => 'array', 'category_history' => 'array', 'disposition_data' => 'array'];

    public function visit() { return $this->belongsTo(Visit::class); }
    public function patient() { return $this->belongsTo(Patient::class); }
    public function doctor() { return $this->belongsTo(User::class, 'doctor_id'); }
    public function observations() { return $this->hasMany(ErObservation::class)->orderByDesc('recorded_at'); }

    public function getTicketAttribute(): string
    {
        return 'G-'.str_pad((string) $this->visit?->queue_no, 3, '0', STR_PAD_LEFT);
    }

    public function minutesInEr(): int
    {
        return (int) $this->arrived_at->diffInMinutes($this->closed_at ?? $this->disposed_at ?? now());
    }

    public function over24h(): bool
    {
        return in_array($this->status, self::ACTIVE, true) && $this->arrived_at->lte(now()->subHours(24));
    }

    public function durationLabel(): string
    {
        $m = $this->minutesInEr();

        return sprintf('%d:%02d', intdiv($m, 60), $m % 60);
    }

    /** Urutan papan: Merah → Kuning → Hijau → Belum triase, lalu datang paling lama di atas. */
    public function sortKey(): array
    {
        return [array_search($this->category, ['merah', 'kuning', 'hijau'], true) === false ? 3 : array_search($this->category, ['merah', 'kuning', 'hijau'], true), $this->arrived_at->timestamp];
    }
}
