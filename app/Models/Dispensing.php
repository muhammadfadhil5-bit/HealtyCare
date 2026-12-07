<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Dispensing extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];
    protected $casts = ['lines' => 'array', 'original_lines' => 'array', 'consults' => 'array', 'dispensed_at' => 'datetime', 'queued_at' => 'datetime', 'preparing_at' => 'datetime', 'prepared_at' => 'datetime'];

    public function preparer()
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }
}
