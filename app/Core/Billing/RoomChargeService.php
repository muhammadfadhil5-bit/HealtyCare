<?php

namespace App\Core\Billing;

use App\Core\Outlet\CurrentOutlet;
use App\Models\Admission;
use App\Models\Entity;
use App\Models\Patient;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rawat inap gaya hotel. Malam dihitung seperti hotel: selisih tanggal check-in dan tanggal check-out (minimal 1 malam).
 * Selama dirawat, malam yang sudah terlewati ditagihkan bertahap (erp:accrue-rooms); sisanya ditagihkan saat pulang/pindah.
 * Penagihan hanya menambah item, tidak pernah mengurangi, jadi tidak ada penghapusan.
 */
class RoomChargeService
{
    public static function admit(Patient $patient, string $roomId, ?int $doctorId, string $payerType = 'umum', ?string $notes = null): Admission
    {
        return DB::transaction(function () use ($patient, $roomId, $doctorId, $payerType, $notes) {
            $room = Entity::for('rooms')->newQuery()->findOrFail($roomId);
            abort_unless($room->is_active && $room->status === 'available', 409, 'Kamar tidak tersedia.');
            abort_if(Admission::where('patient_id', $patient->id)->where('status', 'admitted')->exists(), 409, 'Pasien masih dirawat.');
            $outletId = CurrentOutlet::id();

            $visit = Visit::create([
                'outlet_id' => $outletId, 'patient_id' => $patient->id, 'visit_date' => today(), 'poli' => 'ranap',
                'queue_no' => CurrentOutlet::next("queue:$outletId:".today()->toDateString().':ranap'), 'doctor_id' => $doctorId,
                'payer_type' => $payerType, 'status' => 'in_exam', 'complaint' => $notes,
            ]);
            $invoice = BillingService::openForVisit($visit);
            $room->update(['status' => 'occupied']);

            return Admission::create([
                'outlet_id' => $outletId, 'patient_id' => $patient->id, 'visit_id' => $visit->id, 'invoice_id' => $invoice->id,
                'room_id' => $room->id, 'room_code' => $room->code, 'rate' => $room->rate_per_night, 'check_in' => today(),
                'doctor_id' => $doctorId, 'status' => 'admitted', 'notes' => $notes,
            ]);
        });
    }

    /** Tagihkan malam yang sudah terlewati (check-in s/d hari ini). Mengembalikan jumlah malam yang baru ditagihkan. */
    public static function accrue(Admission $a, ?Carbon $asOf = null): int
    {
        $end = ($asOf ?? today())->copy()->startOfDay();
        $nights = max(0, (int) $a->check_in->copy()->startOfDay()->diffInDays($end));

        return self::billTo($a, $nights);
    }

    public static function discharge(Admission $a): Admission
    {
        return DB::transaction(function () use ($a) {
            abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');
            self::close($a, 'discharged');
            $a->visit->update(['status' => 'done']);

            return $a->fresh();
        });
    }

    /** Pindah kamar: segmen lama ditutup & ditagih, segmen baru dibuka (tagihan tetap satu). */
    public static function transfer(Admission $a, string $newRoomId): Admission
    {
        return DB::transaction(function () use ($a, $newRoomId) {
            abort_unless($a->status === 'admitted', 409, 'Pasien tidak sedang dirawat.');
            $room = Entity::for('rooms')->newQuery()->findOrFail($newRoomId);
            abort_unless($room->is_active && $room->status === 'available', 409, 'Kamar tujuan tidak tersedia.');
            self::close($a, 'transferred');
            $room->update(['status' => 'occupied']);

            return Admission::create([
                'outlet_id' => $a->outlet_id, 'patient_id' => $a->patient_id, 'visit_id' => $a->visit_id, 'invoice_id' => $a->invoice_id,
                'room_id' => $room->id, 'room_code' => $room->code, 'rate' => $room->rate_per_night, 'check_in' => today(), 'doctor_id' => $a->doctor_id, 'status' => 'admitted',
            ]);
        });
    }

    private static function close(Admission $a, string $status): void
    {
        $nights = max(1, (int) $a->check_in->copy()->startOfDay()->diffInDays(today()));
        self::billTo($a, $nights);
        $a->update(['check_out' => today(), 'status' => $status]);

        $room = Entity::for('rooms')->newQuery()->find($a->room_id);
        $room?->update(['status' => 'cleaning']);
        Entity::for('housekeeping_tasks')->newQuery()->create(['outlet_id' => $a->outlet_id, 'room_id' => $a->room_id, 'task' => 'Bersihkan kamar setelah pasien keluar', 'status' => 'todo', 'is_active' => true]);
    }

    private static function billTo(Admission $a, int $nights): int
    {
        $delta = $nights - (int) $a->nights_billed;
        if ($delta <= 0) {
            return 0;
        }
        $invoice = $a->invoice;
        abort_unless($invoice->status === 'open', 409, 'Tagihan rawat inap sudah ditutup.');
        BillingService::addItem($invoice, null, "Kamar {$a->room_code}: {$delta} malam", $delta, (float) $a->rate, 'kamar', $a->room_code);
        $a->update(['nights_billed' => $nights]);

        return $delta;
    }
}
