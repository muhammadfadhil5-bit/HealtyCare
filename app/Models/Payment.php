<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    /** Deposit rawat inap & pengembaliannya tidak dihitung sebagai pembayaran tagihan sampai settlement (Spec Rawat Inap 7, 12). */
    public const DEPOSIT_KINDS = ['deposit', 'deposit_refund'];

    protected $guarded = [];

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'datetime'];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }
}
