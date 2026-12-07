<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Pengajuan diskon / void / refund yang butuh persetujuan supervisor (C06). */
class BillingRequest extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    public const TYPES = ['discount' => 'Diskon', 'void' => 'Void', 'refund' => 'Refund', 'deferred' => 'Tagihan Tertunda', 'drug_return' => 'Retur obat'];
    public const STATUS = ['pending' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    protected $guarded = [];

    protected $casts = ['amount' => 'decimal:2', 'percent' => 'decimal:2', 'decided_at' => 'datetime', 'data' => 'array'];

    public function invoice() { return $this->belongsTo(Invoice::class); }
    public function payment() { return $this->belongsTo(Payment::class); }
    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
}
