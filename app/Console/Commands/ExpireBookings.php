<?php

namespace App\Console\Commands;

use App\Models\Booking;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * K04/C29: saat jam tutup outlet, booking hari itu yang belum check-in → Tidak hadir.
 * Booking hari sebelumnya yang terlewat juga ikut ditandai. Status naik ke cloud lewat outbox.
 */
class ExpireBookings extends Command
{
    protected $signature = 'erp:expire-bookings';
    protected $description = 'Tandai booking yang belum check-in sebagai Tidak hadir setelah jam tutup outlet';

    public function handle(): int
    {
        $closing = Carbon::parse(today()->toDateString().' '.config('erp.booking_closing_time', '21:00'));
        $lastDate = now()->greaterThanOrEqualTo($closing) ? today() : today()->subDay();

        $marked = 0;
        Booking::whereNull('visit_id')->whereIn('status', ['dipesan', 'diterima'])
            ->whereDate('visit_date', '<=', $lastDate)->orderBy('id')->chunkById(100, function ($bookings) use (&$marked) {
                foreach ($bookings as $booking) {
                    DB::transaction(function () use ($booking, &$marked) {
                        $locked = Booking::whereKey($booking->id)->lockForUpdate()->first();
                        if (! $locked || $locked->visit_id || ! $locked->canTransitionTo('tidak_hadir')) return;
                        $locked->transitionTo('tidak_hadir', 'system', ['reason' => 'Tidak check-in sampai jam tutup outlet']);
                        $marked++;
                    });
                }
            });

        $this->info("$marked booking ditandai Tidak hadir.");

        return self::SUCCESS;
    }
}
