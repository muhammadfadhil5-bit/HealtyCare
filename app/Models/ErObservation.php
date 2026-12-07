<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class ErObservation extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['vitals' => 'array', 'recorded_at' => 'datetime'];

    public function recorder() { return $this->belongsTo(User::class, 'recorded_by'); }
}
