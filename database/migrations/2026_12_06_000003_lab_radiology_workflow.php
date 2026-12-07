<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Spec Laboratorium dan Radiologi: status order, sampel, hasil per pemeriksaan, validasi, koreksi, gambar, bacaan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('e_lab_tests', function (Blueprint $t) {
            if (! Schema::hasColumn('e_lab_tests', 'sample_type')) { $t->string('sample_type')->nullable(); }
            if (! Schema::hasColumn('e_lab_tests', 'numeric')) { $t->boolean('numeric')->default(true); }
            if (! Schema::hasColumn('e_lab_tests', 'ref_low')) { $t->decimal('ref_low', 12, 3)->nullable(); }
            if (! Schema::hasColumn('e_lab_tests', 'ref_high')) { $t->decimal('ref_high', 12, 3)->nullable(); }
            if (! Schema::hasColumn('e_lab_tests', 'crit_low')) { $t->decimal('crit_low', 12, 3)->nullable(); }
            if (! Schema::hasColumn('e_lab_tests', 'crit_high')) { $t->decimal('crit_high', 12, 3)->nullable(); }
            if (! Schema::hasColumn('e_lab_tests', 'options')) { $t->string('options')->nullable(); }
        });
        Schema::table('e_lab_orders', function (Blueprint $t) {
            if (! Schema::hasColumn('e_lab_orders', 'doctor_id')) { $t->unsignedBigInteger('doctor_id')->nullable()->index(); }
            if (! Schema::hasColumn('e_lab_orders', 'doctor_name')) { $t->string('doctor_name')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'test_name')) { $t->string('test_name')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'unit')) { $t->string('unit')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'ref_range')) { $t->string('ref_range')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'covered')) { $t->boolean('covered')->default(false); }
            if (! Schema::hasColumn('e_lab_orders', 'sample_type')) { $t->string('sample_type')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'sample_code')) { $t->string('sample_code')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'sampled_at')) { $t->timestamp('sampled_at')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'sampled_by')) { $t->unsignedBigInteger('sampled_by')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'sampled_by_name')) { $t->string('sampled_by_name')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'result_source')) { $t->string('result_source')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'result_flag')) { $t->string('result_flag')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'result_at')) { $t->timestamp('result_at')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'validated_at')) { $t->timestamp('validated_at')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'validated_by')) { $t->unsignedBigInteger('validated_by')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'validated_by_name')) { $t->string('validated_by_name')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'corrected')) { $t->boolean('corrected')->default(false); }
            if (! Schema::hasColumn('e_lab_orders', 'versions')) { $t->json('versions')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'rejections')) { $t->json('rejections')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'cancel_reason')) { $t->text('cancel_reason')->nullable(); }
            if (! Schema::hasColumn('e_lab_orders', 'ready_at')) { $t->timestamp('ready_at')->nullable(); }
        });
        Schema::table('e_rad_orders', function (Blueprint $t) {
            if (! Schema::hasColumn('e_rad_orders', 'doctor_id')) { $t->unsignedBigInteger('doctor_id')->nullable()->index(); }
            if (! Schema::hasColumn('e_rad_orders', 'doctor_name')) { $t->string('doctor_name')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'exam_name')) { $t->string('exam_name')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'covered')) { $t->boolean('covered')->default(false); }
            if (! Schema::hasColumn('e_rad_orders', 'scheduled_at')) { $t->timestamp('scheduled_at')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'started_at')) { $t->timestamp('started_at')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'started_by')) { $t->unsignedBigInteger('started_by')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'started_by_name')) { $t->string('started_by_name')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'images')) { $t->json('images')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'impression')) { $t->text('impression')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'read_at')) { $t->timestamp('read_at')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'read_by_name')) { $t->string('read_by_name')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'corrected')) { $t->boolean('corrected')->default(false); }
            if (! Schema::hasColumn('e_rad_orders', 'versions')) { $t->json('versions')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'cancel_reason')) { $t->text('cancel_reason')->nullable(); }
            if (! Schema::hasColumn('e_rad_orders', 'ready_at')) { $t->timestamp('ready_at')->nullable(); }
        });
        // Status lama → status spec.
        DB::table('e_lab_orders')->where('status', 'ordered')->update(['status' => 'awaiting_sample']);
        DB::table('e_lab_orders')->where('status', 'resulted')->update(['status' => 'validated']);
        DB::table('e_rad_orders')->where('status', 'ordered')->update(['status' => 'awaiting_exam']);
    }

    public function down(): void
    {
        Schema::table('e_lab_tests', fn (Blueprint $t) => $t->dropColumn(['sample_type', 'numeric', 'ref_low', 'ref_high', 'crit_low', 'crit_high', 'options']));
        Schema::table('e_lab_orders', fn (Blueprint $t) => $t->dropColumn(['doctor_id', 'doctor_name', 'test_name', 'unit', 'ref_range', 'covered', 'sample_type', 'sample_code', 'sampled_at', 'sampled_by', 'sampled_by_name', 'result_source', 'result_flag', 'result_at', 'validated_at', 'validated_by', 'validated_by_name', 'corrected', 'versions', 'rejections', 'cancel_reason', 'ready_at']));
        Schema::table('e_rad_orders', fn (Blueprint $t) => $t->dropColumn(['doctor_id', 'doctor_name', 'exam_name', 'covered', 'scheduled_at', 'started_at', 'started_by', 'started_by_name', 'images', 'impression', 'read_at', 'read_by_name', 'corrected', 'versions', 'cancel_reason', 'ready_at']));
    }
};
