<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec HR / SDM (C24–C28): entitas baru, kolom baru di entitas lama, aturan PPh 21/BPJS, lembur, pengingat izin.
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
        // Tabel e_* baru dibuat, tabel lama ditambah kolom yang belum ada.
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

        if (! Schema::hasTable('hr_rules')) {
            Schema::create('hr_rules', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('key');              // bpjs_employee_percent | bpjs_company_percent | leave_quota
                $t->decimal('value', 14, 4);
                $t->string('effective_from', 7); // YYYY-MM
                $t->string('status')->default('pending'); // pending | approved | rejected
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->string('reject_reason', 300)->nullable();
                $t->timestamps();
                $t->index(['key', 'status', 'effective_from']);
            });
        }
        if (! Schema::hasTable('overtimes')) {
            Schema::create('overtimes', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('employee_id', 36)->index();
                $t->date('work_date');
                $t->decimal('hours', 6, 2);
                $t->string('status')->default('diajukan'); // diajukan | menunggu_hr | disetujui | ditolak
                $t->unsignedBigInteger('supervisor_by')->nullable();
                $t->unsignedBigInteger('hr_by')->nullable();
                $t->timestamps();
                $t->unique(['employee_id', 'work_date']);
            });
        }
        if (! Schema::hasTable('license_reminders')) {
            Schema::create('license_reminders', function (Blueprint $t) {
                $t->id();
                $t->string('license_id', 36);
                $t->unsignedSmallInteger('days');   // 90 | 60 | 30
                $t->timestamps();
                $t->unique(['license_id', 'days']);
            });
        }
        // Kolom tahap persetujuan cuti (atasan lalu SDM).
        Schema::table('e_leaves', function (Blueprint $t) {
            if (! Schema::hasColumn('e_leaves', 'supervisor_by')) {
                $t->unsignedBigInteger('supervisor_by')->nullable();
                $t->unsignedBigInteger('hr_by')->nullable();
                $t->unsignedBigInteger('requested_by')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_rules');
        Schema::dropIfExists('overtimes');
        Schema::dropIfExists('license_reminders');
        foreach (['positions', 'employee_documents', 'shift_schedules', 'licenses'] as $k) {
            Schema::dropIfExists("e_$k");
        }
    }
};
