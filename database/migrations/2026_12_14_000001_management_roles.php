<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Spec Role Manajemen: akun menunggu aktivasi, perubahan role menunggu aktivasi, persetujuan tarif; role admin dihapus (akun jadi IT).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'pending_activation')) {
                $t->boolean('pending_activation')->default(false);
                $t->string('pending_role')->nullable();
            }
        });
        if (! Schema::hasTable('tariff_changes')) {
            Schema::create('tariff_changes', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('tariff_id')->nullable();
                $t->string('type');              // create | update
                $t->json('data');
                $t->string('status')->default('pending'); // pending | approved | rejected
                $t->unsignedBigInteger('requested_by');
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->string('reject_reason', 300)->nullable();
                $t->timestamps();
            });
        }
        DB::table('users')->where('role', 'admin')->update(['role' => 'it', 'account_type' => 'MANAJEMEN', 'outlet_id' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tariff_changes');
    }
};
