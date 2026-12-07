<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('ihs_number')->nullable()->after('outlet_id'));

        Schema::create('counters', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->unsignedBigInteger('value');
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('entity');
            $t->string('entity_id');
            $t->string('action');
            $t->json('changes')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['entity', 'entity_id']);
        });

        Schema::create('patients', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');   // outlet tempat pertama kali terdaftar
            $t->string('mrn')->unique();
            $t->char('nik', 16)->nullable()->unique();
            $t->string('name')->index();
            $t->date('birth_date');
            $t->char('sex', 1);                                      // L | P
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->text('allergies')->nullable();
            $t->string('ihs_number')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('patient_payers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('patient_id')->constrained('patients');
            $t->string('type');                                      // bpjs | asuransi | perusahaan
            $t->string('provider_name')->nullable();
            $t->string('policy_no');
            $t->unsignedTinyInteger('priority')->default(1);        // satu pasien boleh banyak penjamin
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('visits', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->foreignUuid('patient_id')->constrained('patients');
            $t->date('visit_date');
            $t->string('poli');
            $t->unsignedInteger('queue_no');
            $t->unsignedBigInteger('doctor_id')->nullable();
            $t->string('payer_type')->default('umum');
            $t->text('complaint')->nullable();
            // registered -> in_exam -> done | cancelled
            $t->string('status')->default('registered')->index();
            $t->text('cancel_reason')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
            $t->unique(['outlet_id', 'visit_date', 'poli', 'queue_no']);
        });

        Schema::create('consultations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('visit_id')->unique()->constrained('visits');
            $t->unsignedBigInteger('doctor_id');
            $t->text('subjective')->nullable();
            $t->text('objective')->nullable();
            $t->text('assessment')->nullable();
            $t->text('plan')->nullable();
            $t->json('vitals')->nullable();          // {td, nadi, suhu, rr, bb, tb}
            $t->json('diagnoses')->nullable();       // [{icd10, name}]
            $t->json('procedures')->nullable();      // [{tariff_id, qty}]
            $t->json('prescriptions')->nullable();   // [{drug_name, dosage, qty, instruction}]
            $t->string('status')->default('draft');  // draft | final
            $t->timestamp('finalized_at')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('tariffs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('category');                  // konsultasi | tindakan | lainnya
            $t->decimal('price', 14, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->foreignUuid('visit_id')->unique()->constrained('visits');
            $t->string('number')->unique();
            $t->decimal('total', 14, 2)->default(0);
            $t->string('status')->default('open');  // open | paid | void
            $t->timestamp('voided_at')->nullable();
            $t->text('void_reason')->nullable();
            $t->unsignedBigInteger('voided_by')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('invoice_id')->constrained('invoices');
            $t->foreignUuid('tariff_id')->nullable()->constrained('tariffs');
            $t->string('description');
            $t->unsignedInteger('qty')->default(1);
            $t->decimal('unit_price', 14, 2);
            $t->decimal('amount', 14, 2);
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('invoice_id')->constrained('invoices');
            $t->string('method');
            $t->string('payer_note')->nullable();
            $t->decimal('amount', 14, 2);            // reversal = nilai negatif; baris asli tidak diubah
            $t->string('kind')->default('payment');  // payment | reversal
            $t->foreignUuid('reverses_id')->nullable();
            $t->text('reason')->nullable();
            $t->unsignedBigInteger('cashier_id');
            $t->timestamp('paid_at');
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('cash_deposits', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->unsignedBigInteger('cashier_id');
            $t->date('business_date');
            $t->decimal('expected', 14, 2);
            $t->decimal('actual', 14, 2);
            $t->text('note')->nullable();
            $t->timestamps();
            $t->unique(['cashier_id', 'business_date']);
        });
    }

    public function down(): void
    {
        foreach (['cash_deposits', 'payments', 'invoice_items', 'invoices', 'tariffs', 'consultations', 'visits', 'patient_payers', 'patients', 'audit_logs', 'counters'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ihs_number'));
    }
};
