<?php

namespace App\Models;

use App\Core\Support\LabStatus;

/** Satu baris = satu pemeriksaan radiologi (tabel e_rad_orders). */
class RadOrder extends Entity
{
    protected $table = 'e_rad_orders';

    protected $casts = ['is_active' => 'boolean', 'covered' => 'boolean', 'corrected' => 'boolean', 'images' => 'array', 'versions' => 'array',
        'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'read_at' => 'datetime', 'ready_at' => 'datetime'];

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return LabStatus::RAD[$this->status] ?? $this->status;
    }
}
