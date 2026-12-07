<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Admission extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];
    public const STATUS = ['admitted' => 'Dirawat', 'discharge_ok' => 'Izin pulang', 'ready_checkout' => 'Siap check-out', 'done' => 'Selesai', 'transferred' => 'Pindah kamar', 'discharged' => 'Pulang'];

    protected $casts = ['check_in' => 'date', 'check_out' => 'date', 'rate' => 'decimal:2', 'checked_in_at' => 'datetime', 'discharge_at' => 'datetime',
        'settled_at' => 'datetime', 'checked_out_at' => 'datetime', 'room_history' => 'array', 'escorts' => 'array', 'discharge_data' => 'array'];

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function request()
    {
        return $this->belongsTo(RoomRequest::class, 'request_id');
    }

    public function progressNotes()
    {
        return $this->hasMany(InpatientNote::class)->orderBy('created_at');
    }

    public function medOrders()
    {
        return $this->hasMany(MedOrder::class)->orderBy('created_at');
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
