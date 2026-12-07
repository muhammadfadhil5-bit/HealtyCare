<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};

use Illuminate\Database\Eloquent\Model;

class PatientPayer extends Model
{
    use HasUuidKey, NoDelete, Auditable;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];
}
