<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Spec Rawat Inap dan Housekeeping (K14, K34). */
return new class extends Migration
{
    public function up(): void
    {
        $base = function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('outlet_id')->index();
        };
        if (! Schema::hasTable('room_classes')) {
            Schema::create('room_classes', function (Blueprint $t) use ($base) {
                $base($t);
                $t->string('code');                       // vip | kelas1 | kelas2 | kelas3
                $t->string('name');
                $t->decimal('deposit', 14, 2)->default(0);
                $t->unsignedInteger('max_escorts')->default(1);
                $t->decimal('escort_fee', 14, 2)->default(0); // per penunggu per malam
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
                $t->unique(['outlet_id', 'code']);
            });
        }
        if (! Schema::hasTable('room_requests')) {
            Schema::create('room_requests', function (Blueprint $t) use ($base) {
                $base($t);
                $t->uuid('patient_id')->index();
                $t->uuid('visit_id')->nullable()->index();   // kunjungan asal (IGD/poli)
                $t->uuid('invoice_id')->nullable();          // folio (dibuat saat diterima)
                $t->string('source');                         // igd | poli | reservasi | rujukan
                $t->unsignedBigInteger('doctor_id')->nullable();
                $t->unsignedBigInteger('requested_by')->nullable();
                $t->text('reason');
                $t->string('room_class');
                $t->string('payer_type')->default('umum');
                $t->dateTime('planned_at')->nullable();
                $t->string('status')->default('waiting')->index(); // waiting | accepted | rejected | done
                $t->uuid('room_id')->nullable();
                $t->text('reject_reason')->nullable();
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->dateTime('decided_at')->nullable();
                $t->uuid('admission_id')->nullable();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        Schema::table('admissions', function (Blueprint $t) {
            if (! Schema::hasColumn('admissions', 'request_id')) {
                $t->uuid('request_id')->nullable();
                $t->string('source')->nullable();
                $t->string('room_class')->nullable();
                $t->dateTime('checked_in_at')->nullable();
                $t->json('room_history')->nullable();
                $t->json('escorts')->nullable();
                $t->dateTime('discharge_at')->nullable();
                $t->string('discharge_type')->nullable();   // pulang | aps | meninggal
                $t->json('discharge_data')->nullable();
                $t->unsignedBigInteger('discharged_by')->nullable();
                $t->dateTime('settled_at')->nullable();
                $t->dateTime('checked_out_at')->nullable();
            }
        });
        if (! Schema::hasTable('inpatient_notes')) {
            Schema::create('inpatient_notes', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('admission_id')->index();
                $t->unsignedBigInteger('author_id');
                $t->string('author_role');
                $t->string('kind');                  // doctor | nurse | instruction
                $t->json('soap')->nullable();
                $t->json('vitals')->nullable();
                $t->text('body')->nullable();
                $t->uuid('corrects_id')->nullable();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('med_orders')) {
            Schema::create('med_orders', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('admission_id')->index();
                $t->uuid('item_id');
                $t->string('drug_name');
                $t->string('dose');
                $t->string('route');
                $t->json('times');
                $t->dateTime('start_at');
                $t->dateTime('stop_at')->nullable();
                $t->unsignedBigInteger('doctor_id');
                $t->unsignedBigInteger('stopped_by')->nullable();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('med_administrations')) {
            Schema::create('med_administrations', function (Blueprint $t) {
                $t->uuid('id')->primary();
                $t->uuid('med_order_id')->index();
                $t->uuid('admission_id')->index();
                $t->dateTime('scheduled_at');
                $t->dateTime('given_at');
                $t->decimal('qty', 10, 2);
                $t->unsignedBigInteger('nurse_id');
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('ward_stock_requests')) {
            Schema::create('ward_stock_requests', function (Blueprint $t) use ($base) {
                $base($t);
                $t->uuid('item_id');
                $t->string('item_name');
                $t->decimal('qty', 10, 2);
                $t->string('status')->default('requested'); // requested | sent | received
                $t->unsignedBigInteger('requested_by');
                $t->unsignedBigInteger('sent_by')->nullable();
                $t->unsignedBigInteger('received_by')->nullable();
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
            });
        }
        Schema::table('stock_movements', function (Blueprint $t) {
            if (! Schema::hasColumn('stock_movements', 'location')) {
                $t->string('location')->nullable()->index(); // null = gudang outlet; 'ward' = stok ruangan rawat inap
            }
        });
        Schema::table('invoices', function (Blueprint $t) {
            if (! Schema::hasColumn('invoices', 'locked_at')) {
                $t->dateTime('locked_at')->nullable(); // folio dikunci saat settlement
            }
        });
        Schema::table('invoice_items', function (Blueprint $t) {
            if (! Schema::hasColumn('invoice_items', 'performer_id')) {
                $t->unsignedBigInteger('performer_id')->nullable();
                $t->string('performer_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['room_classes', 'room_requests', 'inpatient_notes', 'med_orders', 'med_administrations', 'ward_stock_requests'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
