<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('code')->unique();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('outlets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('organization_id')->nullable()->constrained('organizations');
            $t->string('code')->unique();
            $t->string('name');
            $t->string('classification');          // pratama | utama | apotek
            $t->json('services');                  // ['rawat_jalan', ...]
            $t->json('payers')->nullable();        // ['umum','bpjs',...]
            $t->text('address')->nullable();
            $t->string('city')->nullable();
            $t->string('phone')->nullable();
            // pending -> active -> inactive (outlet tidak pernah dihapus)
            $t->string('status')->default('pending');
            $t->char('activation_token_hash', 64)->nullable()->index(); // cloud
            $t->char('sync_key_hash', 64)->nullable()->index();         // cloud
            $t->text('sync_key')->nullable();                           // lokal (terenkripsi)
            $t->timestamp('activated_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->string('app_version')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('sync_outbox', function (Blueprint $t) {
            $t->id();
            $t->string('entity');
            $t->string('entity_id');
            $t->unsignedInteger('version');
            $t->json('payload');
            $t->string('status')->default('pending'); // pending | sent | failed
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
        });

        // Cloud: catatan data yang diterima dari outlet
        Schema::create('sync_inbox', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->string('entity');
            $t->string('entity_id');
            $t->unsignedInteger('version');
            $t->json('payload');
            $t->timestamps();
            $t->unique(['outlet_id', 'entity', 'entity_id', 'version']);
        });

        Schema::create('bookings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->string('patient_name');
            $t->string('phone');
            $t->string('nik', 16)->nullable();
            $t->date('visit_date');
            $t->string('service');
            $t->text('complaint')->nullable();
            $t->string('status')->default('dipesan');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['bookings', 'sync_inbox', 'sync_outbox', 'outlets', 'organizations'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
