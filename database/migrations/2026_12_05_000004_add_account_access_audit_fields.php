<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_type')->default('OUTLET')->index();
            $table->boolean('must_change_password')->default(false);
            $table->unsignedTinyInteger('failed_login_attempts')->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamp('password_changed_at')->nullable();
        });
        DB::table('users')->whereIn('role', ['owner', 'admin', 'hr', 'finance'])->update(['account_type' => 'MANAJEMEN']);

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->uuid('outlet_id')->nullable()->index();
            $table->string('reason')->nullable();
            $table->string('category')->default('nonmedical')->index();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropColumn(['outlet_id', 'reason', 'category']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['account_type', 'must_change_password', 'failed_login_attempts', 'is_locked', 'password_changed_at']));
    }
};
