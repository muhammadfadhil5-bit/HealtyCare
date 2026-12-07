<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('e_doctor_schedules', 'poli')) {
            Schema::table('e_doctor_schedules', function (Blueprint $table) {
                $table->string('poli')->default('umum')->after('doctor_name');
            });
        }
        DB::table('e_doctor_schedules')->whereNull('poli')->update(['poli' => 'umum']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('e_doctor_schedules', 'poli')) {
            Schema::table('e_doctor_schedules', fn (Blueprint $table) => $table->dropColumn('poli'));
        }
    }
};
