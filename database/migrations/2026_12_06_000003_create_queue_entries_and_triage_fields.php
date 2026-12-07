<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spec alur booking → triase:
 * - queue_entries: satu entri antrian per kunjungan per tahap (triase, dokter), nomor tetap.
 * - visits: data triase, jumlah cetak tiket, dan penjamin sementara (menunggu verifikasi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queue_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('outlet_id')->index();
            $table->uuid('visit_id')->index();
            $table->string('stage', 20);                 // triage | doctor
            $table->date('queue_date');
            $table->string('queue_code', 10);            // sama dengan nomor kunjungan, mis. U012
            $table->string('status', 20)->default('waiting'); // waiting | called | serving | done | cancelled
            $table->unsignedBigInteger('position');      // urutan panggil; Lewati = pindah ke paling bawah
            $table->unsignedInteger('skip_count')->default(0);
            $table->unsignedInteger('call_count')->default(0);
            $table->string('room', 60)->nullable();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->unsignedBigInteger('called_by')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['outlet_id', 'queue_date', 'stage', 'status', 'position']);
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->json('triage_data')->nullable();
            $table->unsignedInteger('ticket_print_count')->default(0);
            $table->string('payer_status', 20)->nullable();      // pending | verified | rejected
            $table->string('payer_requested', 30)->nullable();   // penjamin asal saat kunjungan dibuat sebagai Umum
            $table->string('payer_note', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_entries');
        Schema::table('visits', fn (Blueprint $table) => $table->dropColumn(['triage_data', 'ticket_print_count', 'payer_status', 'payer_requested', 'payer_note']));
    }
};
