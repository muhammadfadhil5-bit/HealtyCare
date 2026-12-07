<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec Farmasi Klinik (K09, K19, K20, K21, K30). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispensings', function (Blueprint $t) {
            if (! Schema::hasColumn('dispensings', 'original_lines')) {
                $t->json('original_lines')->nullable();         // resep asli versi 1 (K30), tidak pernah diubah
                $t->json('consults')->nullable();               // catatan konsultasi dokter oleh kasir
                $t->dateTime('queued_at')->nullable();          // masuk Antrian Farmasi (Lunas / IGD)
                $t->unsignedBigInteger('prepared_by')->nullable();
                $t->dateTime('preparing_at')->nullable();
                $t->dateTime('prepared_at')->nullable();
                $t->unsignedInteger('labels_printed')->default(0);
                $t->string('picker')->nullable();               // pasien | keluarga
                $t->string('picker_name')->nullable();
                $t->string('picker_relation')->nullable();
                $t->text('counseling')->nullable();
            }
        });
        Schema::table('billing_requests', function (Blueprint $t) {
            if (! Schema::hasColumn('billing_requests', 'data')) {
                $t->json('data')->nullable();                   // retur obat: baris, jumlah, batch
            }
        });
        if (! Schema::hasTable('pharmacy_requests')) {
            Schema::create('pharmacy_requests', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->string('number');
                $t->json('lines');                               // [{item_id, name, balance, min, suggested, qty}]
                $t->string('status')->default('draft');          // draft | sent | received | received_diff
                $t->unsignedBigInteger('sent_by')->nullable();
                $t->dateTime('sent_at')->nullable();
                $t->unsignedBigInteger('received_by')->nullable();
                $t->dateTime('received_at')->nullable();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('goods_receipts')) {
            Schema::create('goods_receipts', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->uuid('request_id')->nullable();
                $t->string('dist_id')->nullable();
                $t->string('dist_no')->nullable();
                $t->uuid('item_id');
                $t->string('batch_no')->nullable();
                $t->date('expiry')->nullable();
                $t->decimal('shipped', 12, 2);
                $t->decimal('received', 12, 2);
                $t->text('note')->nullable();                    // keterangan selisih (dikirim ke pusat lewat sync)
                $t->unsignedBigInteger('received_by');
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_requests');
        Schema::dropIfExists('goods_receipts');
    }
};
