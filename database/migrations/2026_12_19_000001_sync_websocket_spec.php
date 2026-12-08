<?php

use App\Core\Sync\DocNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Spec Sinkronisasi WebSocket §18: outbox/inbox per data, change_log, konflik, status outlet, potongan lampiran, calon pasien ganda, nomor dokumen baru. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_outbox', function (Blueprint $t) {
            $t->unsignedBigInteger('seq')->nullable()->index();
            $t->unsignedTinyInteger('priority')->default(3);
            $t->string('depends_on')->nullable();      // "tabel:id" induk
            $t->timestamp('sent_at')->nullable();
            $t->index(['status', 'priority', 'seq']);
        });
        Schema::table('sync_inbox', function (Blueprint $t) {
            $t->string('status')->default('applied')->index();   // applied | deferred | failed | rejected
            $t->text('error')->nullable();
            $t->unsignedBigInteger('seq')->nullable();
            $t->string('depends_on')->nullable()->index();
            $t->unsignedSmallInteger('attempts')->default(0);
        });
        Schema::create('change_log', function (Blueprint $t) {
            $t->id();                                  // = cursor
            $t->string('table_name');
            $t->string('row_id');
            $t->uuid('outlet_id')->nullable()->index(); // null = semua outlet
            $t->string('row_updated_at')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['table_name', 'row_id', 'outlet_id', 'row_updated_at'], 'change_log_unique');
        });
        Schema::create('sync_marks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('value')->nullable();
        });
        Schema::create('sync_conflicts', function (Blueprint $t) {
            $t->id();
            $t->uuid('outlet_id')->nullable()->index();
            $t->string('entity');
            $t->string('entity_id');
            $t->string('winner');                      // local | cloud
            $t->unsignedInteger('winning_version')->default(0);
            $t->unsignedInteger('losing_version')->default(0);
            $t->json('losing_payload');
            $t->timestamps();
        });
        Schema::create('outlet_sync_state', function (Blueprint $t) {
            $t->uuid('outlet_id')->primary();
            $t->unsignedBigInteger('last_seq')->default(0);
            $t->unsignedBigInteger('cursor')->default(0);       // cursor turun terakhir yang di-ack outlet
            $t->string('transport')->nullable();              // realtime | periodic
            $t->timestamp('ws_seen_at')->nullable();
            $t->string('app_version')->nullable();
            $t->timestamp('last_backup_at')->nullable();
            $t->unsignedInteger('pending')->default(0);
            $t->unsignedInteger('deferred')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->unsignedInteger('stuck')->default(0);
            $t->timestamp('oldest_pending_at')->nullable();
            $t->timestamps();
        });
        Schema::create('file_chunks', function (Blueprint $t) {
            $t->id();
            $t->uuid('outlet_id')->index();
            $t->string('file_id');
            $t->unsignedInteger('chunk_no');
            $t->unsignedInteger('total');
            $t->string('checksum');                    // sha256 seluruh file
            $t->string('chunk_checksum');
            $t->longText('data');                      // base64
            $t->timestamp('created_at')->nullable();
            $t->unique(['file_id', 'chunk_no']);
        });
        Schema::create('sync_files', function (Blueprint $t) {
            $t->string('file_id')->primary();
            $t->uuid('outlet_id')->index();
            $t->string('name');
            $t->string('mime')->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->string('checksum');
            $t->unsignedInteger('total')->default(1);
            $t->string('path')->nullable();
            $t->string('status')->default('incomplete');   // incomplete | complete
            $t->timestamps();
        });
        Schema::create('patient_duplicates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('outlet_id')->index();            // outlet asal pasien kedua
            $t->uuid('patient_id');                    // pasien kedua (baru)
            $t->uuid('candidate_id');                  // pasien yang lebih dulu ada
            $t->string('reason');                      // nik | identitas
            $t->string('status')->default('pending');  // pending | merged | rejected | undone
            $t->json('snapshot')->nullable();          // data yang dipindah, untuk batal gabung
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->unique(['patient_id', 'candidate_id']);
        });

        $this->renumber();
    }

    /** PT-2 "Ubah tanpa simpan": nomor lama diganti format baru, urut tanggal dibuat; referensinya ikut diganti. */
    private function renumber(): void
    {
        $codes = DB::table('outlets')->pluck('code', 'id');
        $outletDocs = [
            ['invoices', 'number', 'INV', 'outlet_id', 'created_at'],
            ['payments', 'receipt_no', null, null, 'paid_at'],
            ['referrals', 'number', 'RJ', 'outlet_id', 'created_at'],
            ['pos_sales', 'number', 'POS', 'outlet_id', 'created_at'],
            ['pharmacy_requests', 'number', 'PB', 'outlet_id', 'created_at'],
        ];
        $cloudDocs = [
            ['e_purchase_orders', 'po_no', 'PO'], ['purchase_requests', 'number', 'PR'], ['supplier_returns', 'number', 'RTS'],
            ['e_distributions', 'dist_no', 'DST'], ['e_stock_transfers', 'transfer_no', 'MUT'], ['disposals', 'number', 'MSN'],
            ['stock_adjustments', 'number', 'ADJ'], ['warehouse_opnames', 'number', 'OPN'],
        ];
        $isNew = fn ($no) => (bool) preg_match('/^[A-Z]+-[A-Z0-9-]+-\d{4}-\d{4,}$/', (string) $no);
        $maps = [];

        foreach ($outletDocs as [$table, $col, $type, $outletCol, $dateCol]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $col)) {
                continue;
            }
            $q = DB::table($table)->whereNotNull("$table.$col")->select("$table.$col as no", "$table.created_at");
            if ($table === 'payments') {
                $q->leftJoin('invoices', 'invoices.id', '=', 'payments.invoice_id')->addSelect('invoices.outlet_id as oid', 'payments.paid_at as at');
            } else {
                $q->addSelect("$table.$outletCol as oid", "$table.$dateCol as at");
            }
            foreach ($q->orderBy("$table.created_at")->get() as $r) {
                if ($isNew($r->no) || isset($maps[$table][$r->no])) {
                    continue;
                }
                $t = $type ?? (str_starts_with((string) $r->no, 'DP-') ? 'DP' : 'KW');
                $maps[$table][$r->no] = $this->take($t, strtoupper((string) ($codes[$r->oid] ?? 'OUT')), $r->at ?? $r->created_at);
            }
        }
        foreach ($cloudDocs as [$table, $col, $type]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $col)) {
                continue;
            }
            foreach (DB::table($table)->whereNotNull($col)->orderBy('created_at')->get([$col.' as no', 'created_at']) as $r) {
                if ($isNew($r->no) || isset($maps[$table][$r->no])) {
                    continue;
                }
                $maps[$table][$r->no] = $this->take($type, DocNumber::CLOUD_CODE, $r->created_at);
            }
        }

        $cols = array_column(array_merge($outletDocs, $cloudDocs), 1, 0);
        $refs = ['invoices' => [['e_doctor_fees', 'invoice_number'], ['e_package_sales', 'invoice_number']],
            'e_purchase_orders' => [['payables', 'number']], 'e_stock_transfers' => [['e_distributions', 'transfer_no']]];
        foreach ($maps as $table => $map) {
            foreach ($map as $old => $new) {
                DB::table($table)->where($cols[$table], $old)->update([$cols[$table] => $new]);
                foreach ($refs[$table] ?? [] as [$rt, $rc]) {
                    if (Schema::hasTable($rt) && Schema::hasColumn($rt, $rc)) {
                        DB::table($rt)->where($rc, $old)->update([$rc => $new]);
                    }
                }
            }
        }
    }

    /** @var array<string,int> */
    private array $seq = [];

    private function take(string $type, string $code, $at): string
    {
        $prefix = DocNumber::prefix($type, $code, $at ?: now());
        $n = $this->seq[$prefix] = ($this->seq[$prefix] ?? 0) + 1;
        DB::table('counters')->updateOrInsert(['key' => 'doc:'.$prefix], ['value' => $n]);

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public function down(): void
    {
        foreach (['patient_duplicates', 'sync_files', 'file_chunks', 'outlet_sync_state', 'sync_conflicts', 'sync_marks', 'change_log'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('sync_inbox', fn (Blueprint $t) => $t->dropColumn(['status', 'error', 'seq', 'depends_on', 'attempts']));
        Schema::table('sync_outbox', function (Blueprint $t) {
            $t->dropIndex(['status', 'priority', 'seq']);
            $t->dropColumn(['seq', 'priority', 'depends_on', 'sent_at']);
        });
    }
};
