<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Instruksi obat dokter (Spec Rawat Inap 8.2). */
class MedOrder extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['times' => 'array', 'start_at' => 'datetime', 'stop_at' => 'datetime'];

    public function doctor() { return $this->belongsTo(User::class, 'doctor_id'); }
    public function administrations() { return $this->hasMany(MedAdministration::class); }

    public function activeAt(\Illuminate\Support\Carbon $at): bool
    {
        return $this->start_at->lte($at) && (! $this->stop_at || $this->stop_at->gt($at));
    }
}
