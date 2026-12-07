<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Spec Purchasing (C34, C42): kolom PO baru, kontrak harga, min/maks, PR, retur supplier, catatan penerimaan.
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
        // Baris non-medis boleh tanpa barang master.
        DB::table('e_purchase_orders')->where('status', 'pending_approval')->update(['status' => 'pending_owner']);

        if (! Schema::hasTable('purchase_requests')) {
            Schema::create('purchase_requests', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('number')->unique();
                $t->string('source');                 // warehouse | ga | suggestion
                $t->string('item_id', 36)->nullable(); // kosong untuk non-medis di luar master barang
                $t->string('description')->nullable();
                $t->decimal('qty', 14, 2);
                $t->string('reason', 300)->nullable();
                $t->date('needed_by')->nullable();
                $t->string('status')->default('diajukan'); // diajukan | diproses | ditolak
                $t->string('po_id', 36)->nullable()->index();
                $t->unsignedBigInteger('requested_by')->nullable();
                $t->string('reject_reason', 300)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('supplier_returns')) {
            Schema::create('supplier_returns', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('number')->unique();
                $t->string('item_id', 36);
                $t->string('batch_no');
                $t->decimal('qty', 14, 2);
                $t->decimal('unit_price', 14, 2)->default(0);
                $t->string('reason', 300);
                $t->string('supplier_id', 36)->nullable();
                $t->string('po_id', 36)->nullable();
                $t->string('status')->default('diajukan'); // diajukan | diproses | dikirim | dikonfirmasi
                $t->unsignedBigInteger('requested_by')->nullable();
                $t->unsignedBigInteger('processed_by')->nullable();
                $t->decimal('payable_cut', 14, 2)->default(0);
                $t->decimal('credit_amount', 14, 2)->default(0); // PT-5: piutang supplier bila hutang sudah lunas
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('po_receipts')) {
            Schema::create('po_receipts', function (Blueprint $t) {
                $t->id();
                $t->string('po_id', 36)->index();
                $t->string('result');              // accepted | rejected
                $t->text('detail')->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('payables') && ! Schema::hasColumn('payables', 'returned_amount')) {
            Schema::table('payables', fn (Blueprint $t) => $t->decimal('returned_amount', 14, 2)->default(0));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_requests');
        Schema::dropIfExists('supplier_returns');
        Schema::dropIfExists('po_receipts');
        Schema::dropIfExists('e_supplier_prices');
        Schema::dropIfExists('e_stock_levels');
    }
};
