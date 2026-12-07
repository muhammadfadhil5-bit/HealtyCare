<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->string('scope')->default('layanan');      // layanan | tindakan | obat | alkes | kamar (dipakai aturan cover)
            $t->string('code')->nullable();
        });
        Schema::table('invoices', function (Blueprint $t) {
            $t->json('coverage')->nullable();             // [{payer_id,label,amount,lines:[...]}]
            $t->decimal('coverage_total', 14, 2)->default(0);
        });
        Schema::table('consultations', fn (Blueprint $t) => $t->json('orders')->nullable());   // [{type: lab|rad, id}]
        Schema::table('users', function (Blueprint $t) {
            $t->char('nik', 16)->nullable();
            $t->boolean('is_active')->default(true);
            $t->text('two_factor_secret')->nullable();
            $t->boolean('two_factor_enabled')->default(false);
        });
        Schema::table('bookings', fn (Blueprint $t) => $t->unsignedInteger('version')->default(0));

        // Rawat inap gaya hotel: satu baris = satu segmen menginap di satu kamar
        Schema::create('admissions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->foreignUuid('patient_id')->constrained('patients');
            $t->foreignUuid('visit_id')->constrained('visits');
            $t->foreignUuid('invoice_id')->constrained('invoices');
            $t->uuid('room_id');
            $t->string('room_code');
            $t->decimal('rate', 14, 2);                   // tarif per malam saat check-in
            $t->date('check_in');
            $t->date('check_out')->nullable();
            $t->unsignedInteger('nights_billed')->default(0);
            $t->string('status')->default('admitted');    // admitted | transferred | discharged
            $t->unsignedBigInteger('doctor_id')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admissions');
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn('version'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['nik', 'is_active', 'two_factor_secret', 'two_factor_enabled']));
        Schema::table('consultations', fn (Blueprint $t) => $t->dropColumn('orders'));
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(['coverage', 'coverage_total']));
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn(['scope', 'code']));
    }
};
