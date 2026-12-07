<?php

namespace App\Core\Queue;

use App\Core\Outlet\CurrentOutlet;
use App\Models\Patient;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * K01 "Jadikan Kunjungan" / "Pendaftaran Baru": membuat kunjungan berstatus Menunggu triase,
 * memberi nomor antrian tetap, dan memasukkannya ke Antrian Triase.
 *
 * Penjamin selain Umum yang belum Terverifikasi → kunjungan memakai Umum dulu,
 * penjamin asal disimpan (payer_requested) sampai petugas klik Ganti Penjamin.
 */
class VisitRegistrar
{
    public const ACTIVE_STATUSES = ['triage_waiting', 'in_triage', 'registered', 'in_exam'];

    public static function register(Patient $patient, array $data, ?string $payerVerification = null): Visit
    {
        return DB::transaction(function () use ($patient, $data, $payerVerification) {
            $outletId = CurrentOutlet::id();
            $date = $data['visit_date'] ?? today()->toDateString();
            $payer = $data['payer_type'] ?? 'umum';
            $payerFields = ['payer_type' => $payer, 'payer_status' => null, 'payer_requested' => null, 'payer_note' => null];
            if ($payer !== 'umum' && $payerVerification !== 'verified') {
                $payerFields = [
                    'payer_type' => 'umum', 'payer_requested' => $payer,
                    'payer_status' => $payerVerification === 'rejected' ? 'rejected' : 'pending',
                    'payer_note' => $data['payer_note'] ?? null,
                ];
            } elseif ($payer !== 'umum') {
                $payerFields['payer_status'] = 'verified';
            }

            $visit = Visit::create([
                'outlet_id' => $outletId, 'patient_id' => $patient->id, 'visit_date' => $date, 'poli' => $data['poli'],
                'doctor_id' => $data['doctor_id'] ?? null, 'complaint' => $data['complaint'] ?? null,
                'queue_no' => self::nextQueueNo($outletId, $date, $data['poli']),
                'status' => 'triage_waiting', 'registration_data' => $data['registration_data'] ?? null,
            ] + $payerFields);
            StageQueue::enqueue($visit, 'triage');

            return $visit;
        });
    }

    /**
     * Nomor antrian berikutnya per outlet/tanggal/poli. Bila penghitung tertinggal dari nomor yang sudah
     * terpakai (mis. data impor/seed), penghitung dimajukan supaya nomor tidak bentrok.
     */
    private static function nextQueueNo(string $outletId, string $date, string $poli): int
    {
        $key = "queue:$outletId:$date:$poli";
        $next = CurrentOutlet::next($key);
        $used = (int) Visit::where('outlet_id', $outletId)->whereDate('visit_date', $date)->where('poli', $poli)->max('queue_no');
        if ($next <= $used) {
            $next = $used + 1;
            DB::table('counters')->where('key', $key)->update(['value' => $next]);
        }

        return $next;
    }

    /** Pasien masih punya kunjungan aktif di poli yang sama hari ini. */
    public static function hasActiveVisit(Patient $patient, string $poli, ?string $date = null): bool
    {
        return Visit::where('patient_id', $patient->id)->whereDate('visit_date', $date ?? today())->where('poli', $poli)
            ->whereIn('status', self::ACTIVE_STATUSES)->exists();
    }
}
