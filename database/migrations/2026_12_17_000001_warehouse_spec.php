<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Spec Gudang Pusat (C41, C35): opname pusat, penyesuaian, pemusnahan, transfer, karantina, kiriman berkurir.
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
        if (! Schema::hasTable('warehouse_opnames')) {
            Schema::create('warehouse_opnames', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('number')->unique();
                $t->string('status')->default('counting'); // counting (gudang beku) | pending | approved | rejected→counting
                $t->longText('lines');                     // [{item_id,batch_no,expiry,system,actual}]
                $t->unsignedBigInteger('started_by')->nullable();
                $t->unsignedBigInteger('finished_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->string('reject_reason', 300)->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->timestamp('approved_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('stock_adjustments')) {
            Schema::create('stock_adjustments', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('number')->unique();
                $t->string('source')->default('manual'); // manual | opname | transit_loss
                $t->string('item_id', 36);
                $t->string('batch_no')->nullable();
                $t->date('expiry')->nullable();
                $t->decimal('qty', 14, 2);               // + masuk, − keluar
                $t->decimal('value', 14, 2)->default(0); // HPP FEFO
                $t->string('reason', 300);
                $t->string('ref_id', 36)->nullable();
                $t->string('status')->default('pending'); // pending | approved | rejected
                $t->unsignedBigInteger('requested_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('disposals')) {
            Schema::create('disposals', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('number')->unique();
                $t->string('item_id', 36);
                $t->string('batch_no');
                $t->decimal('qty', 14, 2);
                $t->string('location')->nullable();      // null = stok biasa (batch kedaluwarsa) | quarantine
                $t->string('reason', 300);
                $t->string('return_id', 36)->nullable();
                $t->string('status')->default('pending'); // pending | approved | done | rejected
                $t->decimal('value', 14, 2)->default(0);
                $t->string('ba_file')->nullable();
                $t->date('ba_date')->nullable();
                $t->string('witnesses', 300)->nullable();
                $t->string('method', 200)->nullable();
                $t->unsignedBigInteger('requested_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('supplier_returns') && ! Schema::hasColumn('supplier_returns', 'location')) {
            Schema::table('supplier_returns', fn (Blueprint $t) => $t->string('location')->nullable());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_opnames');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('disposals');
        Schema::dropIfExists('e_stock_transfers');
    }
};
