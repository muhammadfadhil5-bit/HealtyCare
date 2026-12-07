<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec Kasir dan Split Bill: shift kasir, baris pembayaran rinci, persetujuan (void/refund/diskon), piutang penjamin, saldo pasien.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cashier_shifts')) {
            Schema::create('cashier_shifts', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->unsignedBigInteger('cashier_id')->index();
                $t->decimal('opening_cash', 14, 2)->default(0);
                $t->timestamp('opened_at');
                $t->timestamp('closed_at')->nullable();
                $t->decimal('expected_cash', 14, 2)->nullable();
                $t->decimal('counted_cash', 14, 2)->nullable();
                $t->decimal('difference', 14, 2)->nullable();
                $t->string('difference_reason', 300)->nullable();
                $t->json('summary')->nullable();
                $t->string('status')->default('open'); // open | closed | deposited
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        Schema::table('payments', function (Blueprint $t) {
            foreach ([
                'shift_id' => fn () => $t->uuid('shift_id')->nullable()->index(),
                'receipt_no' => fn () => $t->string('receipt_no')->nullable()->index(),
                'payer_type' => fn () => $t->string('payer_type')->nullable(),   // pasien | keluarga | lainnya
                'payer_name' => fn () => $t->string('payer_name')->nullable(),
                'reference' => fn () => $t->string('reference')->nullable(),
                'cash_received' => fn () => $t->decimal('cash_received', 14, 2)->nullable(),
                'change_amount' => fn () => $t->decimal('change_amount', 14, 2)->default(0),
                'card_fee' => fn () => $t->decimal('card_fee', 14, 2)->default(0),
                'status' => fn () => $t->string('status')->default('accepted'),  // accepted | pending_void | voided
                'print_count' => fn () => $t->unsignedInteger('print_count')->default(0),
            ] as $col => $add) {
                if (! Schema::hasColumn('payments', $col)) {
                    $add();
                }
            }
        });
        if (! Schema::hasColumn('invoices', 'discount_total')) {
            Schema::table('invoices', fn (Blueprint $t) => $t->decimal('discount_total', 14, 2)->default(0));
        }
        if (! Schema::hasColumn('invoice_items', 'note')) {
            Schema::table('invoice_items', fn (Blueprint $t) => $t->string('note')->nullable());
        }
        if (! Schema::hasColumn('patients', 'balance')) {
            Schema::table('patients', fn (Blueprint $t) => $t->decimal('balance', 14, 2)->default(0));
        }
        if (! Schema::hasTable('billing_requests')) {
            Schema::create('billing_requests', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->uuid('invoice_id')->index();
                $t->uuid('payment_id')->nullable()->index();
                $t->string('type');             // discount | void | refund
                $t->decimal('amount', 14, 2)->default(0);
                $t->decimal('percent', 5, 2)->nullable();
                $t->string('refund_method')->nullable(); // tunai | saldo
                $t->string('reason', 300);
                $t->string('status')->default('pending'); // pending | approved | rejected
                $t->unsignedBigInteger('requested_by');
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->string('reject_reason', 300)->nullable();
                $t->uuid('shift_id')->nullable();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('receivables')) {
            Schema::create('receivables', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('outlet_id')->index();
                $t->uuid('invoice_id')->index();
                $t->string('payer_label');
                $t->string('insurer_id')->nullable();
                $t->decimal('amount', 14, 2);
                $t->string('status')->default('open');
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('receivables');
        Schema::dropIfExists('billing_requests');
        Schema::dropIfExists('cashier_shifts');
    }
};
