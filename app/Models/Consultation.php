<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Consultation extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['vitals' => 'array', 'diagnoses' => 'array', 'procedures' => 'array', 'prescriptions' => 'array', 'orders' => 'array', 'addenda' => 'array', 'referral' => 'array', 'finalized_at' => 'datetime'];

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }
}
