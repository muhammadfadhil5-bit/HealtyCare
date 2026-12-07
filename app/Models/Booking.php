<?php

namespace App\Models;

use App\Core\Support\HasUuidKey;
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasUuidKey, Syncable;

    protected $guarded = [];

    protected $casts = ['visit_date' => 'date', 'birth_date' => 'date', 'status_history' => 'array'];

    /** hangus = status lama sebelum ada Tidak hadir; tetap dikenali untuk data lama. */
    public const STATUSES = ['dipesan' => 'Dipesan', 'diterima' => 'Diterima cabang', 'hadir' => 'Hadir', 'selesai' => 'Selesai', 'tidak_hadir' => 'Tidak hadir', 'batal' => 'Dibatalkan', 'hangus' => 'Hangus'];

    public const BADGES = ['dipesan' => 'badge-info', 'diterima' => 'badge-primary', 'hadir' => 'badge-success', 'selesai' => 'badge-neutral', 'tidak_hadir' => 'badge-warning', 'batal' => 'badge-error', 'hangus' => 'badge-warning'];

    /** Status yang memakai kuota slot. */
    public const HOLDS_QUOTA = ['dipesan', 'diterima', 'hadir', 'selesai'];

    /** Transisi yang diizinkan (spec 5.1). Selesai, Tidak hadir, Batal adalah status akhir. */
    public const TRANSITIONS = [
        'dipesan' => ['diterima', 'batal', 'tidak_hadir'],
        'diterima' => ['hadir', 'batal', 'tidak_hadir'],
        'hadir' => ['selesai'],
    ];

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    /** Ubah status dengan riwayat; menolak transisi yang tidak diizinkan. */
    public function transitionTo(string $status, string $source, array $extra = [], array $attributes = []): self
    {
        abort_unless($this->canTransitionTo($status), 409, 'Booking '.($this->booking_code ?: $this->id).' berstatus '.(self::STATUSES[$this->status] ?? $this->status).' dan tidak bisa diubah menjadi '.(self::STATUSES[$status] ?? $status).'.');
        $history = $this->status_history ?? [];
        $history[] = ['status' => $status, 'at' => now()->toIso8601String(), 'source' => $source] + $extra;
        $this->update(['status' => $status, 'status_history' => $history] + $attributes);

        return $this;
    }

    public function outlet()
    {
        return $this->belongsTo(Outlet::class);
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }
}
