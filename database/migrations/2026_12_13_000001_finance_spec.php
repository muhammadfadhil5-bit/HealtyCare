<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Spec Keuangan (C12–C16, C27): status jurnal, setoran, rekonsiliasi, piutang, hutang, approval, tutup buku.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('e_journals', function (Blueprint $t) {
            if (! Schema::hasColumn('e_journals', 'status')) {
                $t->string('status')->default('posted')->index(); // posted | pending | rejected
                $t->string('source')->default('auto');            // auto | manual
                $t->date('original_date')->nullable();            // transaksi telat ke bulan tertutup
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('approved_by')->nullable();
                $t->string('reject_reason', 300)->nullable();
            }
        });
        if (! Schema::hasColumn('e_insurers', 'term_days')) {
            Schema::table('e_insurers', fn (Blueprint $t) => $t->integer('term_days')->nullable());
        }
        Schema::table('cash_deposits', function (Blueprint $t) {
            if (! Schema::hasColumn('cash_deposits', 'finance_status')) {
                $t->string('finance_status')->default('waiting'); // waiting | pending_approval | received
                $t->decimal('bank_amount', 14, 2)->nullable();
                $t->string('diff_reason', 300)->nullable();
                $t->unsignedBigInteger('received_by')->nullable();
                $t->timestamp('received_at')->nullable();
                $t->unsignedInteger('version')->default(1);
            }
        });
        Schema::table('receivables', function (Blueprint $t) {
            if (! Schema::hasColumn('receivables', 'due_date')) {
                $t->date('due_date')->nullable();
                $t->decimal('paid_amount', 14, 2)->default(0);
                $t->decimal('written_off', 14, 2)->default(0);
                $t->boolean('billed')->default(false);
            }
        });
        if (! Schema::hasTable('payables')) {
            Schema::create('payables', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('po_id')->unique();
                $t->string('number');
                $t->string('supplier_id')->nullable();
                $t->string('supplier_name')->nullable();
                $t->decimal('amount', 14, 2);
                $t->decimal('paid_amount', 14, 2)->default(0);
                $t->date('invoice_date');
                $t->date('due_date');
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('finance_approvals')) {
            Schema::create('finance_approvals', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('type');           // journal | deposit_diff | write_off | payable | fee
                $t->string('ref_id')->nullable();
                $t->string('title');
                $t->decimal('amount', 14, 2)->default(0);
                $t->json('payload')->nullable();
                $t->string('status')->default('pending'); // pending | approved | rejected
                $t->unsignedBigInteger('requested_by');
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->string('reject_reason', 300)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('finance_periods')) {
            Schema::create('finance_periods', function (Blueprint $t) {
                $t->string('period', 7)->primary(); // YYYY-MM
                $t->string('status');               // closed | reopened
                $t->string('note', 300)->nullable();
                $t->unsignedBigInteger('closed_by')->nullable();
                $t->timestamp('closed_at')->nullable();
                $t->unsignedBigInteger('reopened_by')->nullable();
                $t->timestamp('reopened_at')->nullable();
                $t->string('reopen_reason', 300)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('bank_statement_lines')) {
            Schema::create('bank_statement_lines', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->string('batch');
                $t->string('bank_account');
                $t->date('date');
                $t->string('description')->nullable();
                $t->decimal('amount', 14, 2);
                $t->string('status')->default('unmatched'); // matched | unmatched | follow_up
                $t->string('journal_id')->nullable()->unique();
                $t->string('note', 300)->nullable();
                $t->unsignedBigInteger('uploaded_by');
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['bank_statement_lines', 'finance_periods', 'finance_approvals', 'payables'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
