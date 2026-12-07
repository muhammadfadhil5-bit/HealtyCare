<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('booking_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('outlet_id')->constrained('outlets')->cascadeOnDelete();
            $table->uuid('booking_id');
            $table->string('booking_code');
            $table->string('patient_name');
            $table->string('poli')->nullable();
            $table->string('doctor_name')->nullable();
            $table->date('visit_date')->nullable();
            $table->string('visit_time')->nullable();
            $table->string('booking_status')->default('dipesan');
            $table->unsignedInteger('cloud_version')->default(0);
            $table->timestamp('cloud_updated_at')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'booking_id']);
            $table->index(['outlet_id', 'archived_at', 'is_read']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_notifications');
    }
};
