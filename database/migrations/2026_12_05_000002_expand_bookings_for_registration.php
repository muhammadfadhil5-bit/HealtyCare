<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->string('booking_code')->nullable()->unique();
            $t->string('identity_type')->nullable(); // NIK | NIK_WALI | PASPOR
            $t->string('identity_number')->nullable();
            $t->string('guardian_nik', 16)->nullable();
            $t->date('birth_date')->nullable();
            $t->char('sex', 1)->nullable();
            $t->text('address')->nullable();
            $t->string('visit_time')->nullable();
            $t->foreignUuid('visit_id')->nullable()->unique()->constrained('visits');
            $t->json('status_history')->nullable();
        });

        Schema::table('patients', function (Blueprint $t) {
            $t->string('identity_type')->nullable();
            $t->string('identity_number')->nullable()->index();
            $t->string('guardian_nik', 16)->nullable()->index();
            $t->string('passport_no')->nullable()->index();
        });
        Schema::table('visits', fn (Blueprint $t) => $t->json('registration_data')->nullable());
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->dropForeign(['visit_id']);
            $t->dropUnique(['visit_id']);
            $t->dropUnique(['booking_code']);
            $t->dropColumn(['booking_code', 'identity_type', 'identity_number', 'guardian_nik', 'birth_date', 'sex', 'address', 'visit_time', 'visit_id', 'status_history']);
        });
        Schema::table('patients', fn (Blueprint $t) => $t->dropColumn(['identity_type', 'identity_number', 'guardian_nik', 'passport_no']));
        Schema::table('visits', fn (Blueprint $t) => $t->dropColumn('registration_data'));
    }
};
