<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('sync_uuid')->nullable()->unique();
            $table->string('username')->nullable()->unique();
            $table->string('contact')->nullable();
            $table->string('account_source')->default('CLOUD');
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->uuid('sync_uuid')->nullable()->unique();
            $table->uuid('actor_sync_uuid')->nullable()->index();
        });
        foreach (DB::table('users')->whereNull('username')->orderBy('id')->get(['id', 'email']) as $user) {
            DB::table('users')->where('id', $user->id)->update(['username' => $user->email, 'sync_uuid' => (string) Str::uuid()]);
        }
        foreach (DB::table('users')->whereNull('sync_uuid')->orderBy('id')->get(['id']) as $user) {
            DB::table('users')->where('id', $user->id)->update(['sync_uuid' => (string) Str::uuid()]);
        }
        foreach (DB::table('audit_logs')->whereNull('sync_uuid')->orderBy('id')->get(['id', 'user_id']) as $audit) {
            DB::table('audit_logs')->where('id', $audit->id)->update([
                'sync_uuid' => (string) Str::uuid(),
                'actor_sync_uuid' => DB::table('users')->where('id', $audit->user_id)->value('sync_uuid'),
            ]);
        }

        Schema::create('password_reset_audits', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->uuid('user_sync_uuid')->nullable()->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->uuid('actor_sync_uuid')->nullable()->index();
            $table->string('source', 16);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_audits');
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropColumn(['sync_uuid', 'actor_sync_uuid']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['sync_uuid', 'username', 'contact', 'account_source', 'created_by']));
    }
};
