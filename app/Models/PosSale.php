<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class PosSale extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];
    protected $casts = ['items' => 'array', 'payments' => 'array', 'total' => 'decimal:2'];
}
