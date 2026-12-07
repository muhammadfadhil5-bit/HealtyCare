<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Spec Farmasi Klinik (K21). */
class PharmacyRequest extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['lines' => 'array', 'sent_at' => 'datetime', 'received_at' => 'datetime'];
}
