<?php

namespace App\Models;

use App\Core\Support\LabStatus;

/** Satu baris = satu pemeriksaan lab dalam order kunjungan (tabel e_lab_orders). */
class LabOrder extends Entity
{
    protected $table = 'e_lab_orders';

    protected $casts = ['is_active' => 'boolean', 'covered' => 'boolean', 'corrected' => 'boolean', 'self_validated' => 'boolean', 'versions' => 'array', 'result_components' => 'array', 'rejections' => 'array',
        'sampled_at' => 'datetime', 'result_at' => 'datetime', 'validated_at' => 'datetime', 'ready_at' => 'datetime'];

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }

    public function test()
    {
        return $this->belongsTo(LabTest::class, 'test_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return LabStatus::LAB[$this->status] ?? $this->status;
    }
}
