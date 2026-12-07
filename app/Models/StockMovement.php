<?php

namespace App\Models;

use App\Core\Support\HasUuidKey;
use Illuminate\Database\Eloquent\Model;

/** Ledger stok: tidak boleh diubah atau dihapus. Koreksi = baris baru. */
class StockMovement extends Model
{
    use HasUuidKey;

    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['qty' => 'decimal:2', 'expiry' => 'date'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Ledger stok tidak boleh diubah.'));
        static::deleting(fn () => throw new \LogicException('Ledger stok tidak boleh dihapus.'));
    }
}
