<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Spec Integrasi Antar Departemen: serah terima (handoffs), rekap fee disahkan, rekonsiliasi, pengecualian periode tertutup, status sinkron outlet.
return new class extends Migration
{
    private function column(Blueprint $t, string $name, array $f): void
    {
        match ($f['t']) {
            'text' => $t->text($name)->nullable(),
            'int' => $t->integer($name)->nullable(),
            'decimal' => $t->decimal($name, 14, 2)->nullable(),
            'date' => $t->date($name)->nullable(),
            'bool' => $t->boolean($name)->default(false),
            'ref' => $t->string($name, 36)->nullable()->index(),
            default => $t->string($name)->nullable(),
        };
    }

    public function up(): void
    {
        foreach (config('entities') as $key => $spec) {
            $table = "e_$key";
            if (! Schema::hasTable($table)) {
                Schema::create($table, function (Blueprint $t) use ($spec) {
                    $t->uuid('id')->primary();
                    $t->uuid('outlet_id')->nullable()->index();
                    foreach ($spec['fields'] as $name => $f) {
                        if ($name !== 'outlet_id') {
                            $this->column($t, $name, $f);
                        }
                    }
                    $t->boolean('is_active')->default(true);
                    $t->unsignedInteger('version')->default(0);
                    $t->timestamps();
                });

                continue;
            }
            $missing = array_filter($spec['fields'], fn ($f, $name) => ! Schema::hasColumn($table, $name), ARRAY_FILTER_USE_BOTH);
            if ($missing) {
                Schema::table($table, function (Blueprint $t) use ($missing) {
                    foreach ($missing as $name => $f) {
                        $this->column($t, $name, $f);
                    }
                });
            }
        }
        if (! Schema::hasTable('handoffs')) {
            Schema::create('handoffs', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('type', 10)->index();          // H1–H25
                $t->string('title');
                $t->string('from_dept')->nullable();
                $t->string('from_role')->nullable();
                $t->string('to_dept')->nullable();
                $t->string('to_role')->index();
                $t->uuid('to_outlet_id')->nullable();
                $t->string('ref_type');
                $t->string('ref_id', 100);
                $t->string('url')->nullable();
                $t->decimal('amount', 14, 2)->nullable();
                $t->timestamp('due_at')->nullable();
                $t->string('status')->default('menunggu'); // menunggu | diproses | ditolak | selesai
                $t->timestamp('done_at')->nullable();
                $t->timestamps();
                $t->unique(['type', 'ref_type', 'ref_id']);
            });
        }
        if (! Schema::hasTable('fee_verifications')) {
            Schema::create('fee_verifications', function (Blueprint $t) {
                $t->id();
                $t->string('period', 7);
                $t->longText('fee_ids');
                $t->unsignedInteger('count')->default(0);
                $t->decimal('total', 14, 2)->default(0);
                $t->unsignedBigInteger('verified_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('reconciliation_items')) {
            Schema::create('reconciliation_items', function (Blueprint $t) {
                $t->id();
                $t->string('period', 7)->index();
                $t->string('code', 4);
                $t->string('scope')->default('');        // outlet / tanggal
                $t->string('label');
                $t->decimal('a', 16, 2)->default(0);
                $t->decimal('b', 16, 2)->default(0);
                $t->decimal('diff', 16, 2)->default(0);
                $t->boolean('report_only')->default(false);
                $t->string('note', 300)->nullable();
                $t->unsignedBigInteger('noted_by')->nullable();
                $t->timestamps();
                $t->unique(['period', 'code', 'scope']);
            });
        }
        if (! Schema::hasTable('period_exceptions')) {
            Schema::create('period_exceptions', function (Blueprint $t) {
                $t->id();
                $t->string('journal_no')->unique();
                $t->string('period', 7)->index();
                $t->date('date');
                $t->uuid('outlet_id')->nullable();
                $t->string('message', 400);
                $t->longText('payload');
                $t->string('status')->default('open'); // open | posted
                $t->timestamps();
            });
        }
        if (! Schema::hasColumn('outlets', 'outbox_pending')) {
            Schema::table('outlets', function (Blueprint $t) {
                $t->unsignedInteger('outbox_pending')->nullable();
                $t->timestamp('last_push_at')->nullable();
                $t->timestamp('complete_until')->nullable(); // data lengkap sampai (sinkron & antrean kosong)
            });
        }
        if (! Schema::hasTable('outlet_sync_status')) {
            Schema::create('outlet_sync_status', function (Blueprint $t) {
                $t->id();
                $t->uuid('outlet_id');
                $t->string('entity');
                $t->timestamp('last_at');
                $t->unique(['outlet_id', 'entity']);
            });
        }
        if (Schema::hasTable('e_packages')) {
            DB::table('e_packages')->whereNull('approval_status')->update(['approval_status' => 'approved']); // paket lama dianggap sudah disetujui
        }
    }

    public function down(): void
    {
        foreach (['handoffs', 'fee_verifications', 'reconciliation_items', 'period_exceptions', 'outlet_sync_status'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
