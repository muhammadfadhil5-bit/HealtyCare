<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec IGD & Observasi (K18). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('er_cases')) {
            Schema::create('er_cases', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->uuid('visit_id')->unique();
                $t->uuid('patient_id')->index();
                $t->string('status')->default('triage_waiting')->index();
                $t->string('category')->nullable();          // merah | kuning | hijau
                $t->string('arrival_mode');
                $t->string('escort_name')->nullable();
                $t->string('escort_phone')->nullable();
                $t->dateTime('arrived_at');
                $t->json('triage')->nullable();              // tanda vital, alasan tidak diukur, anamnesis
                $t->dateTime('triaged_at')->nullable();
                $t->unsignedBigInteger('triaged_by')->nullable();
                $t->json('category_history')->nullable();
                $t->unsignedBigInteger('doctor_id')->nullable();
                $t->dateTime('handled_at')->nullable();
                $t->dateTime('observation_started_at')->nullable();
                $t->string('disposition')->nullable();
                $t->json('disposition_data')->nullable();
                $t->dateTime('disposed_at')->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('er_observations')) {
            Schema::create('er_observations', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('er_case_id')->index();
                $t->json('vitals')->nullable();
                $t->text('note')->nullable();
                $t->unsignedBigInteger('recorded_by')->nullable();
                $t->dateTime('recorded_at');
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        Schema::table('patients', function (Blueprint $t) {
            if (! Schema::hasColumn('patients', 'is_temporary')) {
                $t->boolean('is_temporary')->default(false);
                $t->uuid('merged_into_id')->nullable()->index();
                $t->string('temp_mrn')->nullable()->index();
            }
        });
        Schema::table('invoices', function (Blueprint $t) {
            if (! Schema::hasColumn('invoices', 'deferred_at')) {
                $t->dateTime('deferred_at')->nullable();
            }
        });
        Schema::table('billing_requests', function (Blueprint $t) {
            if (! Schema::hasColumn('billing_requests', 'responsible_name')) {
                $t->string('responsible_name')->nullable();
                $t->string('responsible_phone')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('er_observations');
        Schema::dropIfExists('er_cases');
        Schema::table('patients', fn (Blueprint $t) => $t->dropColumn(['is_temporary', 'merged_into_id', 'temp_mrn']));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('deferred_at'));
        Schema::table('billing_requests', fn (Blueprint $t) => $t->dropColumn(['responsible_name', 'responsible_phone']));
    }
};
