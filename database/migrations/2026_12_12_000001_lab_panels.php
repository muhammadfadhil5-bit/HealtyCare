<?php

use App\Core\Lab\SupportOrders;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pemeriksaan panel (mis. Darah Lengkap): beberapa parameter, masing-masing dengan nilai rujukan & penanda. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('e_lab_tests', function (Blueprint $t) {
            if (! Schema::hasColumn('e_lab_tests', 'components')) {
                $t->json('components')->nullable(); // [{code, name, unit, ref_low, ref_high, crit_low, crit_high}]
            }
        });
        Schema::table('e_lab_orders', function (Blueprint $t) {
            if (! Schema::hasColumn('e_lab_orders', 'result_components')) {
                $t->json('result_components')->nullable(); // [{code, name, value, unit, ref, flag}]
            }
        });
        DB::table('e_lab_tests')->where('code', 'LAB-DL')->whereNull('components')
            ->update(['components' => json_encode(SupportOrders::CBC), 'numeric' => true, 'unit' => null, 'ref_range' => 'Lihat per parameter']);
    }

    public function down(): void
    {
        Schema::table('e_lab_tests', fn (Blueprint $t) => $t->dropColumn('components'));
        Schema::table('e_lab_orders', fn (Blueprint $t) => $t->dropColumn('result_components'));
    }
};
