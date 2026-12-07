<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** outlet_id adalah UUID; migrasi kasir/rekam medis sempat memakai bigint. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['cashier_shifts', 'billing_requests', 'receivables', 'patient_documents'] as $table) {
            if (Schema::hasColumn($table, 'outlet_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->uuid('outlet_id')->change());
            }
        }
    }

    public function down(): void {}
};
