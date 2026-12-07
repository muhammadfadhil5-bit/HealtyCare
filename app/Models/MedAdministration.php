<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;


class MedAdministration extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['scheduled_at' => 'datetime', 'given_at' => 'datetime', 'qty' => 'decimal:2'];

    public function nurse() { return $this->belongsTo(User::class, 'nurse_id'); }
}
