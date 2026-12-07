<?php

namespace App\Core\Booking;

use App\Models\Booking;
use Illuminate\Support\Facades\DB;

class BookingScheduleService
{
    /** Jadwal berubah/ditiadakan: batalkan semua booking yang belum menjadi kunjungan. */
    public function cancelUnconverted(string $scheduleId, string $reason = 'Jadwal praktik berubah'): int
    {
        $count = 0;
        Booking::where('schedule_id', $scheduleId)
            ->whereNull('visit_id')
            ->whereIn('status', ['dipesan', 'diterima'])
            ->orderBy('id')
            ->chunkById(100, function ($bookings) use (&$count, $reason) {
                foreach ($bookings as $booking) {
                    DB::transaction(function () use ($booking, &$count, $reason) {
                        $locked = Booking::whereKey($booking->id)->lockForUpdate()->first();
                        if (! $locked || $locked->visit_id || ! in_array($locked->status, ['dipesan', 'diterima'], true)) return;
                        $history = $locked->status_history ?? [];
                        $history[] = ['status' => 'batal', 'at' => now()->toIso8601String(), 'source' => 'cloud', 'reason' => $reason];
                        $locked->update(['status' => 'batal', 'status_history' => $history]);
                        $count++;
                    });
                }
            });

        return $count;
    }
}
