<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['total' => 'decimal:2', 'coverage_total' => 'decimal:2', 'discount_total' => 'decimal:2', 'coverage' => 'array', 'status_history' => 'array', 'voided_at' => 'datetime', 'deferred_at' => 'datetime', 'locked_at' => 'datetime'];

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function getPaidAttribute(): float
    {
        return round((float) $this->payments()->whereNotIn('kind', Payment::DEPOSIT_KINDS)->sum('amount'), 2);
    }

    public function getPatientDueAttribute(): float
    {
        return round((float) $this->total - (float) $this->coverage_total, 2);
    }

    /** Sisa dibayar pasien = total − bagian penjamin − diskon − pembayaran (Spec Kasir 6.3). */
    public function getDueAttribute(): float
    {
        return max(0, round((float) $this->total - (float) $this->coverage_total - (float) $this->discount_total, 2));
    }

    public function getRemainingAttribute(): float
    {
        return max(0, round($this->due - $this->paid, 2));
    }

    public function getOverpaidAttribute(): float
    {
        return max(0, round($this->paid - $this->due, 2));
    }

    /** Status tagihan untuk layar kasir (Spec Kasir 8.1). */
    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'void') {
            return 'Void';
        }
        if ($this->deferred_at && $this->status === 'open') {
            return 'Tertunda';
        }
        if ($this->status === 'paid') {
            return $this->overpaid > 0.001 ? 'Lunas, ada kelebihan bayar' : 'Lunas';
        }

        return $this->paid > 0.001 ? 'Sebagian dibayar' : 'Belum dibayar';
    }

    /** Pembayaran sebagian hanya untuk rawat inap dan korporasi (Spec Kasir 1). */
    public function getAllowsPartialAttribute(): bool
    {
        // Spec IGD 10: pembayaran sebagian juga untuk IGD dengan disposisi Rujuk atau Meninggal.
        return $this->visit && ($this->visit->payer_type === 'perusahaan' || Admission::where('visit_id', $this->visit_id)->exists()
            || ErCase::where('visit_id', $this->visit_id)->whereIn('disposition', ['dirujuk', 'meninggal'])->exists());
    }
}
