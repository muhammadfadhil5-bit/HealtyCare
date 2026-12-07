<?php

namespace App\Models;

use App\Core\Support\{Auditable, HasUuidKey, NoDelete};
use App\Core\Sync\Syncable;
use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    use HasUuidKey, NoDelete, Auditable, Syncable;

    protected $guarded = [];

    protected $casts = ['visit_date' => 'date', 'registration_data' => 'array', 'triage_data' => 'array', 'back_referral' => 'array'];

    /** registered = Menunggu dokter (sudah selesai triase). */
    public const STATUS = ['triage_waiting' => 'Menunggu triase', 'in_triage' => 'Sedang triase', 'registered' => 'Menunggu dokter', 'in_exam' => 'Diperiksa dokter', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan', 'no_show' => 'Tidak hadir'];

    /** Teks lokasi pasien di layar Antrean (spec 4A) untuk baris yang sudah lewat pendaftaran. */
    /** Tujuan pasien setelah Selesai Periksa (Spec Halaman Dokter bagian 9). */
    public const DESTINATION = ['cashier_lab' => 'Kasir (bayar penunjang) → Lab & radiologi', 'lab' => 'Lab & radiologi', 'cashier_pharmacy' => 'Kasir & farmasi', 'ranap' => 'Rawat Inap (permintaan kamar)'];

    public const LOCATION = ['in_triage' => 'Ruang perawat', 'registered' => 'Menunggu dokter', 'in_exam' => 'Ruang dokter', 'done' => 'Selesai'];

    public const PAYER_STATUS = ['pending' => 'Menunggu verifikasi', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'];

    protected static function booted(): void
    {
        static::updated(function (self $visit) {
            if (! $visit->wasChanged('status')) {
                return;
            }
            \App\Core\Queue\StageQueue::syncFromVisit($visit);
            // Booking: Hadir → Selesai saat kunjungan yang terhubung selesai.
            if ($visit->status === 'done') {
                Booking::where('visit_id', $visit->id)->where('status', 'hadir')->get()->each(fn (Booking $b) => $b->transitionTo('selesai', 'system'));
            }
        });
    }

    /** Teks lokasi pasien di daftar Antrean (Spec Laboratorium dan Radiologi 6.3). */
    public function locationLabel(): string
    {
        if ($this->status === 'done') {
            $active = $this->queueEntries()->whereIn('stage', ['lab', 'rad'])->whereIn('status', QueueEntry::ACTIVE)->pluck('stage')->all();
            if ($active) {
                return collect($active)->map(fn ($s) => \App\Core\Lab\SupportOrders::ROOM[$s])->unique()->join(' & ');
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('e_lab_orders') && (\App\Models\LabOrder::where('visit_id', $this->id)->where('status', 'awaiting_payment')->exists()
                || \App\Models\RadOrder::where('visit_id', $this->id)->where('status', 'awaiting_payment')->exists())) {
                return 'Kasir';
            }

            if (\App\Core\Emr\ReferralService::pickupPending($this->id)) {
                return 'Ambil surat · Pendaftaran'; // Spec Rujukan RJ4
            }

            if (in_array($this->destination, ['cashier_lab', 'lab'], true) && \Illuminate\Support\Facades\Schema::hasTable('e_lab_orders')) {
                // Semua antrian penunjang sudah lewat: tampilkan status hasil, bukan arah awal.
                $pending = \App\Models\LabOrder::where('visit_id', $this->id)->whereNotIn('status', ['validated', 'cancelled'])->exists()
                    || \App\Models\RadOrder::where('visit_id', $this->id)->whereNotIn('status', ['done', 'cancelled'])->exists();

                return $pending ? 'Menunggu hasil penunjang' : 'Selesai · hasil penunjang lengkap';
            }

            return $this->destination ? self::DESTINATION[$this->destination] : self::LOCATION['done'];
        }

        return self::LOCATION[$this->status] ?? '—';
    }

    public function queueEntries()
    {
        return $this->hasMany(QueueEntry::class)->orderBy('created_at');
    }

    public function booking()
    {
        return $this->hasOne(Booking::class);
    }

    public function getQueueCodeAttribute(): string
    {
        if (! empty($this->attributes['ticket_code'])) {
            return $this->attributes['ticket_code']; // rujukan internal: tiket tetap sama (Spec Rujukan 1.2)
        }

        if ($this->poli === 'igd') {
            return 'G-'.str_pad((string) $this->queue_no, 3, '0', STR_PAD_LEFT); // sama dengan tiket kasus IGD
        }

        return strtoupper(substr($this->poli, 0, 1)).str_pad((string) $this->queue_no, 3, '0', STR_PAD_LEFT);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function consultation()
    {
        return $this->hasOne(Consultation::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }
}
