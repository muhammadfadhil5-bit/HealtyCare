<?php

namespace App\Core\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BookingNotificationSync
{
    /** Create a notification on first cloud arrival; update the same notice when its cloud version changes. */
    public static function notify(array $booking, string $outletId, bool $isNew): void
    {
        if (! Schema::hasTable('booking_notifications')) {
            return;
        }

        $recipients = DB::table('users')->where('outlet_id', $outletId)->where('role', 'registration')->where('is_active', true)->pluck('id');
        $payload = [
            'outlet_id' => $outletId,
            'booking_id' => $booking['id'],
            'booking_code' => $booking['booking_code'] ?? $booking['id'],
            'patient_name' => $booking['patient_name'] ?? 'Pasien',
            'poli' => $booking['poli'] ?? $booking['service'] ?? '',
            'doctor_name' => $booking['doctor_name'] ?? '',
            'visit_date' => $booking['visit_date'] ?? null,
            'visit_time' => $booking['visit_time'] ?? null,
            'booking_status' => $booking['status'] ?? 'dipesan',
            'cloud_version' => (int) ($booking['version'] ?? 0),
            'cloud_updated_at' => $booking['updated_at'] ?? now()->toDateTimeString(),
            'updated_at' => now(),
        ];

        foreach ($recipients as $userId) {
            $existing = DB::table('booking_notifications')->where('user_id', $userId)->where('booking_id', $booking['id'])->first();
            if (! $existing) {
                DB::table('booking_notifications')->insert($payload + [
                    'user_id' => $userId,
                    'is_read' => false,
                    'archived_at' => null,
                    'created_at' => now(),
                ]);
                continue;
            }

            if (! $isNew && (int) $payload['cloud_version'] > (int) $existing->cloud_version) {
                DB::table('booking_notifications')->where('id', $existing->id)->update($payload + ['is_read' => false, 'archived_at' => null]);
            }
        }
    }
}
