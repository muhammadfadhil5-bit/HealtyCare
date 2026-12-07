<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Buku stok (ledger): hanya tambah baris, tidak pernah diubah/dihapus. outlet_id NULL = Gudang Pusat.
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('outlet_id')->nullable()->index();
            $t->uuid('item_id')->index();
            $t->string('batch_no')->nullable();
            $t->date('expiry')->nullable();
            $t->decimal('qty', 14, 2);               // + masuk, - keluar
            $t->string('type');                      // receipt_supplier | distribution_in | dispense | pos_sale | return_to_central | return_in | void_reversal | adjustment
            $t->string('ref_type')->nullable();
            $t->string('ref_id')->nullable();
            $t->string('note')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['outlet_id', 'item_id']);
        });

        Schema::create('dispensings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->foreignUuid('visit_id')->unique()->constrained('visits');
            $t->string('status')->default('pending');   // pending | validated | dispensed
            $t->json('lines');                           // [{drug_name, dosage, qty, instruction, item_id, item_name, price, substituted}]
            $t->unsignedBigInteger('validated_by')->nullable();
            $t->unsignedBigInteger('dispensed_by')->nullable();
            $t->timestamp('dispensed_at')->nullable();
            $t->decimal('total', 14, 2)->default(0);
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });

        Schema::create('pos_sales', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('outlet_id')->constrained('outlets');
            $t->string('number')->unique();
            $t->decimal('total', 14, 2);
            $t->string('status')->default('completed');  // completed | void
            $t->json('items');                           // [{item_id,name,qty,price,amount,movements:[{batch_no,expiry,qty}]}]
            $t->json('payments');                        // [{method, amount}]
            $t->unsignedBigInteger('cashier_id');
            $t->text('void_reason')->nullable();
            $t->unsignedBigInteger('voided_by')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['pos_sales', 'dispensings', 'stock_movements'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
