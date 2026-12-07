<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec Halaman Dokter: tujuan pasien setelah Selesai Periksa (bagian 9) dan addendum RME terkunci (C46).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', fn (Blueprint $t) => $t->string('destination')->nullable());
        Schema::table('consultations', fn (Blueprint $t) => $t->json('addenda')->nullable());
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $t) => $t->dropColumn('destination'));
        Schema::table('consultations', fn (Blueprint $t) => $t->dropColumn('addenda'));
    }
};
