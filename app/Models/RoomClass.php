<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Kelas kamar: nominal deposit, maksimal penunggu dan biayanya (Spec Rawat Inap 1, C03). */
class RoomClass extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['deposit' => 'decimal:2', 'escort_fee' => 'decimal:2'];

    public static function of(?string $outletId, ?string $code): ?self
    {
        return self::where('outlet_id', $outletId)->where('code', $code)->first();
    }
}
