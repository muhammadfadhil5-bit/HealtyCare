<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec Rekam Medis: persetujuan berbagi riwayat (C38), rujukan (K10), dokumen pasien (K07).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('patients', 'share_history')) {
            Schema::table('patients', fn (Blueprint $t) => $t->boolean('share_history')->default(false));
        }
        if (! Schema::hasColumn('consultations', 'referral')) {
            Schema::table('consultations', fn (Blueprint $t) => $t->json('referral')->nullable());
        }
        if (! Schema::hasTable('patient_documents')) {
            Schema::create('patient_documents', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->uuid('patient_id')->index();
                $t->uuid('visit_id')->nullable()->index();
                $t->string('category');
                $t->string('name');
                $t->string('path');
                $t->unsignedBigInteger('uploaded_by')->nullable();
                $t->string('uploaded_by_name')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_documents');
        Schema::table('consultations', fn (Blueprint $t) => $t->dropColumn('referral'));
        Schema::table('patients', fn (Blueprint $t) => $t->dropColumn('share_history'));
    }
};
