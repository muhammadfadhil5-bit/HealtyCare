<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

/** Rujukan keluar / internal (Spec Rujukan K10). Tanpa hapus (C46). */
class Referral extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    public const KIND = ['keluar' => 'Keluar', 'internal' => 'Internal'];

    public const URGENCY = ['elektif' => 'Elektif', 'segera' => 'Segera', 'gawat' => 'Gawat darurat'];

    public const STATUS = [
        'awaiting_payment' => 'Menunggu pembayaran', 'awaiting_bpjs' => 'Menunggu nomor rujukan', 'ready' => 'Siap diambil',
        'ready_revision' => 'Siap diambil (revisi)', 'handed' => 'Diserahkan', 'needs_revision' => 'Perlu cetak revisi',
        'handed_revision' => 'Diserahkan (revisi)', 'registered' => 'Selesai (didaftarkan)',
    ];

    /** Status yang boleh diserahkan (Serahkan & Cetak / Serahkan Revisi). */
    public const HANDABLE = ['ready', 'ready_revision', 'needs_revision'];

    protected $casts = ['dx' => 'array', 'history' => 'array', 'pickups' => 'array', 'handed_at' => 'datetime', 'original_printed_at' => 'datetime'];

    public function visit() { return $this->belongsTo(Visit::class); }
    public function patient() { return $this->belongsTo(Patient::class); }
    public function doctor() { return $this->belongsTo(User::class, 'doctor_id'); }

    public function target(): string
    {
        return $this->kind === 'internal' ? (\App\Core\Outlet\CurrentOutlet::polis()[$this->specialty] ?? $this->specialty).' (internal)'
            : trim($this->facility_name.', '.(config('erp.referral_specialties')[$this->specialty] ?? $this->specialty), ', ');
    }
}
