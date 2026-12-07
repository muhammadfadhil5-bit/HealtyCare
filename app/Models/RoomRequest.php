<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Permintaan Kamar (Spec Rawat Inap 6). */
class RoomRequest extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    public const SOURCE = ['igd' => 'IGD', 'poli' => 'Poli', 'reservasi' => 'Reservasi', 'rujukan' => 'Rujukan'];

    public const STATUS = ['waiting' => 'Menunggu', 'accepted' => 'Diterima', 'rejected' => 'Ditolak', 'done' => 'Selesai'];

    protected $casts = ['planned_at' => 'datetime', 'decided_at' => 'datetime'];

    public function patient() { return $this->belongsTo(Patient::class); }
    public function visit() { return $this->belongsTo(Visit::class); }
    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function doctor() { return $this->belongsTo(User::class, 'doctor_id'); }

    public function late(): bool
    {
        return $this->status === 'waiting' && $this->created_at->lte(now()->subMinutes(30));
    }

    /** Pasien Umum bukan dari IGD wajib deposit sebelum check-in. */
    public function needsDepositBeforeCheckIn(): bool
    {
        return $this->payer_type === 'umum' && $this->source !== 'igd';
    }
}
