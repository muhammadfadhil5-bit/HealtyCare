<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Kredensial hanya diisi di cloud (terenkripsi lewat cast model)
        Schema::create('satusehat_credentials', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->constrained('organizations');
            $t->string('environment')->default('sandbox');
            $t->text('client_id');
            $t->text('client_secret');
            $t->text('organization_ihs_id');
            $t->timestamps();
        });

        Schema::create('satusehat_submissions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->string('source_type');            // mis. encounter
            $t->string('source_id');
            $t->unsignedInteger('source_version')->default(1);
            $t->string('status')->default('PENDING')->index();
            $t->json('payload');                  // data klinis dari outlet
            $t->json('response')->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamp('next_retry_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            // idempotensi: satu sumber + versi hanya satu pengiriman
            $t->unique(['outlet_id', 'source_type', 'source_id', 'source_version'], 'ss_idempotent');
        });

        // Cache nomor IHS pasien/nakes hasil pencarian via NIK
        Schema::create('satusehat_identities', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('subject_type');           // patient | practitioner
            $t->char('nik_hash', 64)->index();
            $t->string('ihs_number')->nullable();
            $t->timestamps();
            $t->unique(['subject_type', 'nik_hash']);
        });
    }

    public function down(): void
    {
        foreach (['satusehat_identities', 'satusehat_submissions', 'satusehat_credentials'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
