<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Aturan dua orang lab: catat siapa yang mengisi hasil, supaya validasi oleh analis lain. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('e_lab_orders', function (Blueprint $t) {
            if (! Schema::hasColumn('e_lab_orders', 'result_by')) {
                $t->unsignedBigInteger('result_by')->nullable();
                $t->string('result_by_name')->nullable();
                $t->boolean('self_validated')->default(false); // divalidasi oleh pengisi hasil (hanya satu analis bertugas)
            }
        });
    }

    public function down(): void
    {
        Schema::table('e_lab_orders', fn (Blueprint $t) => $t->dropColumn(['result_by', 'result_by_name', 'self_validated']));
    }
};
