<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->uuid('schedule_id')->nullable()->index();
            $table->string('doctor_name')->nullable();
            $table->string('poli')->nullable();
        });

        // Safely connect old bookings only when one matching schedule exists.
        DB::table('bookings')->whereNull('schedule_id')->orderBy('id')->chunkById(100, function ($bookings) {
            foreach ($bookings as $booking) {
                if (! $booking->visit_time) continue;
                $weekday = (string) Carbon::parse($booking->visit_date)->dayOfWeekIso;
                $matches = DB::table('e_doctor_schedules')->where('outlet_id', $booking->outlet_id)->where('weekday', $weekday)
                    ->where('is_active', true)->where('start_time', '<=', $booking->visit_time)->where('end_time', '>', $booking->visit_time)->limit(2)->get();
                if ($matches->count() !== 1) continue;
                $schedule = $matches->first();
                DB::table('bookings')->where('id', $booking->id)->update([
                    'schedule_id' => $schedule->id,
                    'doctor_name' => $schedule->doctor_name,
                    'poli' => ['rawat_jalan' => 'umum', 'poli_gigi' => 'gigi', 'kia' => 'kia', 'poli_kecantikan' => 'kecantikan', 'igd' => 'igd'][$booking->service] ?? null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['schedule_id']);
            $table->dropColumn(['schedule_id', 'doctor_name', 'poli']);
        });
    }
};
