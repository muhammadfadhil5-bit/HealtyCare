<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// C30: jadwal praktik terhubung ke akun dokter (dipakai sidebar dokter per poli). Isi awal dari nama yang cocok persis.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('e_doctor_schedules', 'doctor_id')) {
            Schema::table('e_doctor_schedules', fn (Blueprint $t) => $t->unsignedBigInteger('doctor_id')->nullable()->index()->after('outlet_id'));
        }
        $doctors = DB::table('users')->where('role', 'doctor')->pluck('id', 'name');
        foreach (DB::table('e_doctor_schedules')->whereNull('doctor_id')->get(['id', 'doctor_name']) as $s) {
            if (isset($doctors[$s->doctor_name])) {
                DB::table('e_doctor_schedules')->where('id', $s->id)->update(['doctor_id' => $doctors[$s->doctor_name]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('e_doctor_schedules', fn (Blueprint $t) => $t->dropColumn('doctor_id'));
    }
};
