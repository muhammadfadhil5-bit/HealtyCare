<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Spec Rujukan (K10): rujukan keluar/internal, master faskes tujuan [tambahan], rujuk balik. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('referrals')) {
            Schema::create('referrals', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->uuid('visit_id')->index();
                $t->uuid('patient_id')->index();
                $t->unsignedBigInteger('doctor_id');
                $t->string('number')->nullable();
                $t->string('kind');                        // keluar | internal
                $t->uuid('facility_id')->nullable();
                $t->string('facility_name')->nullable();
                $t->string('specialty')->nullable();       // poli/spesialis tujuan (keluar) atau poli internal
                $t->json('dx')->nullable();                // {icd10, name}
                $t->text('reason');
                $t->text('findings')->nullable();
                $t->text('therapy')->nullable();
                $t->string('urgency')->nullable();         // elektif | segera | gawat
                $t->string('payer_type')->default('umum');
                $t->string('bpjs_no')->nullable();
                $t->string('status')->index();
                $t->unsignedInteger('revision')->default(0);
                $t->json('history')->nullable();           // versi lama (tidak berlaku)
                $t->unsignedInteger('copies')->default(0);
                $t->dateTime('original_printed_at')->nullable();
                $t->dateTime('handed_at')->nullable();
                $t->unsignedBigInteger('handed_by')->nullable();
                $t->json('pickups')->nullable();           // [{at, by, picker, name, relation, revision}]
                $t->uuid('new_visit_id')->nullable();      // rujukan internal
                $t->string('verify_token', 40)->unique();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        Schema::table('visits', function (Blueprint $t) {
            if (! Schema::hasColumn('visits', 'ticket_code')) {
                $t->string('ticket_code')->nullable();     // rujukan internal: tiket tetap sama
                $t->json('back_referral')->nullable();      // rujuk balik: asal, nomor, tanggal, scan
            }
        });
        if (! Schema::hasTable('e_facilities')) {
            Schema::create('e_facilities', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->nullable()->index();
                foreach (['code', 'name', 'type', 'bpjs_code', 'phone'] as $c) $t->string($c)->nullable();
                $t->text('address')->nullable();
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('version')->default(0);
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
        Schema::table('visits', fn (Blueprint $t) => $t->dropColumn(['ticket_code', 'back_referral']));
    }
};
