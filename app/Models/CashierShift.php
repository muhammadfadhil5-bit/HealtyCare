<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Shift kasir (K12/K31): Dibuka → Ditutup → Disetor. */
class CashierShift extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    public const STATUS = ['open' => 'Dibuka', 'closed' => 'Ditutup', 'deposited' => 'Disetor'];

    protected $guarded = [];

    protected $casts = ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'summary' => 'array', 'opening_cash' => 'decimal:2', 'expected_cash' => 'decimal:2', 'counted_cash' => 'decimal:2', 'difference' => 'decimal:2'];

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public static function openFor(int $cashierId): ?self
    {
        return self::where('cashier_id', $cashierId)->where('status', 'open')->first();
    }
}
