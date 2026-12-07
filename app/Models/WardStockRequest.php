<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Minta Isi Ulang stok ruangan (Spec Rawat Inap 9). */
class WardStockRequest extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    public const STATUS = ['requested' => 'Diminta', 'sent' => 'Dikirim', 'received' => 'Diterima'];

    protected $casts = ['qty' => 'decimal:2'];
}
