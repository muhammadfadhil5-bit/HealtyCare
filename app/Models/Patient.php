<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['birth_date' => 'date', 'is_active' => 'boolean', 'share_history' => 'boolean', 'is_temporary' => 'boolean'];

    public function mergedInto()
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function payers()
    {
        return $this->hasMany(PatientPayer::class)->orderBy('priority');
    }

    public function visits()
    {
        return $this->hasMany(Visit::class)->latest('visit_date');
    }

    public function getAgeAttribute(): int
    {
        return $this->birth_date->age;
    }

    public function getPassportAttribute(): ?string
    {
        return $this->passport_no;
    }
}
