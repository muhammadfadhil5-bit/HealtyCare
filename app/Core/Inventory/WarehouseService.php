<?php

namespace App\Core\Inventory;

use App\Core\Finance\AutoJournal;
use App\Core\Finance\FinanceOps;
use App\Core\Procurement\ProcurementService;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Spec Gudang Pusat (C41, C35): opname dengan gudang beku, distribusi FEFO berkurir, kirim sebagian,
 * selisih penerimaan, transfer antar outlet lewat pusat, karantina retur, pemusnahan, dan penyesuaian.
 * Semua perubahan stok tetap lewat StockService (ledger, tanpa edit/hapus).
 */
class WarehouseService
{
    public const QUARANTINE = 'quarantine';

    public const MIN_SHIP_DAYS = 30;   // K11: sisa < 30 hari tidak boleh didistribusikan

    public const WARN_DAYS = 90;       // peringatan mendekati kedaluwarsa

    public const LATE_DAYS = 3;        // PT-8 [asumsi]: kiriman belum dikonfirmasi > 3 hari ditandai merah

    public const FROZEN = 'Gudang sedang stok opname. Transaksi stok ditunda sampai opname selesai.';

    public const SELF_APPROVE = 'Anda tidak dapat menyetujui pengajuan Anda sendiri.';

    public const BA_REQUIRED = 'Unggah berita acara pemusnahan sebelum menyelesaikan.';

    public const EXPENSE_ACCOUNT = '5940'; // Beban Persediaan (PT-10 [asumsi])

    // ---------- Gudang beku ----------

    public static function activeOpname(): ?object
    {
        return DB::table('warehouse_opnames')->whereIn('status', ['counting', 'pending'])->latest()->first();
    }

    public static function isFrozen(): bool
    {
        return self::activeOpname() !== null;
    }

    public static function assertNotFrozen(): void
    {
        if (self::isFrozen()) {
            throw ValidationException::withMessages(['stock' => self::FROZEN]);
        }
    }

    private static function fail(string $msg, string $key = 'stock'): never
    {
        throw ValidationException::withMessages([$key => $msg]);
    }

    private static function notSelf(?int $requester, User $by): void
    {
        if ($requester && $requester === $by->id) {
            self::fail(self::SELF_APPROVE, 'approve');
        }
    }

    // ---------- HPP FEFO ----------

    /** Harga pokok per batch: harga PO yang memasukkan batch itu; tanpa PO → harga beli master. */
    public static function unitCost(string $itemId, ?string $batch): float
    {
        $poNo = $batch ? DB::table('stock_movements')->whereNull('outlet_id')->where('item_id', $itemId)->where('batch_no', $batch)->where('ref_type', 'purchase_order')->value('ref_id') : null;
        $po = $poNo ? DB::table('e_purchase_orders')->where('po_no', $poNo)->value('id') : null;
        $price = $po ? DB::table('e_po_items')->where('po_id', $po)->where('item_id', $itemId)->value('unit_price') : null;

        return round((float) ($price ?? DB::table('e_items')->where('id', $itemId)->value('price_buy')), 2);
    }

    /** Nilai persediaan pusat (FEFO per batch). */
    public static function inventoryValue(): float
    {
        $sum = 0.0;
        foreach (DB::table('e_items')->pluck('id') as $id) {
            foreach (StockService::batches(null, $id) as $b) {
                $sum += $b['qty'] * self::unitCost($id, $b['batch_no']);
            }
        }

        return round($sum, 2);
    }

    // ---------- Distribusi ----------

    /** Batch yang boleh dikirim: belum kedaluwarsa dan sisa ≥ 30 hari, FEFO. */
    public static function shippable(string $itemId): array
    {
        $limit = now()->addDays(self::MIN_SHIP_DAYS)->toDateString();

        return array_values(array_filter(StockService::batches(null, $itemId), fn ($b) => ! $b['expiry'] || substr((string) $b['expiry'], 0, 10) >= $limit));
    }

    public static function shippableQty(string $itemId): float
    {
        return round(array_sum(array_column(self::shippable($itemId), 'qty')), 2);
    }

    /**
     * Siapkan distribusi (status Disiapkan): stok pusat keluar FEFO, melewati batch sisa < 30 hari.
     * $partial = true → kirim yang ada saja. Mengembalikan [dist_no, qty terkirim].
     */
    public static function prepare(string $outletId, string $itemId, float $qty, ?string $notes = null, bool $partial = false, array $extra = []): array
    {
        self::assertNotFrozen();
        $avail = self::shippableQty($itemId);
        if ($avail <= 0.0001) {
            $near = collect(StockService::batches(null, $itemId))->first(fn ($b) => $b['expiry'] && substr((string) $b['expiry'], 0, 10) >= now()->toDateString());
            self::fail($near
                ? "Batch {$near['batch_no']} kedaluwarsa ".substr((string) $near['expiry'], 0, 10).' (kurang dari 30 hari) dan tidak dapat didistribusikan.'
                : 'Stok tidak cukup (tersedia 0, diminta '.$qty.').');
        }
        if ($avail + 0.0001 < $qty && ! $partial) {
            self::fail('Stok tidak cukup (tersedia '.$avail.', diminta '.$qty.').');
        }
        $send = min($qty, $avail);
        $no = ProcurementService::nextNumber('DST', 'e_distributions', 'dist_no');
        DB::transaction(function () use ($outletId, $itemId, $send, $notes, $no, $extra) {
            $left = $send;
            foreach (self::shippable($itemId) as $b) {
                if ($left <= 0.0001) {
                    break;
                }
                $take = min($left, $b['qty']);
                StockService::issue(null, $itemId, $take, 'distribution_out', 'distribution', $no, $notes, $b['batch_no']);
                Entity::for('distributions')->newQuery()->create($extra + [
                    'dist_no' => $no, 'outlet_id' => $outletId, 'item_id' => $itemId, 'qty' => $take, 'batch_no' => $b['batch_no'], 'expiry' => $b['expiry'],
                    'status' => 'prepared', 'notes' => $notes, 'is_active' => true,
                ]);
                $left -= $take;
            }
        });

        return [$no, $send];
    }

    /** K8: isi kurir/sopir dan resi → Dalam perjalanan (outlet bisa menerima). */
    public static function ship(string $distNo, string $courier, string $tracking): void
    {
        $rows = Entity::for('distributions')->newQuery()->where('dist_no', $distNo)->where('status', 'prepared')->get();
        abort_if($rows->isEmpty(), 409, 'Distribusi tidak dalam status Disiapkan.');
        foreach ($rows as $r) {
            $r->update(['status' => 'sent', 'courier' => $courier, 'tracking_no' => $tracking, 'shipped_at' => today()->toDateString()]);
        }
    }

    /** Batal hanya sebelum dikirim: stok kembali ke batch yang sama. */
    public static function cancel(string $distNo): void
    {
        $rows = Entity::for('distributions')->newQuery()->where('dist_no', $distNo)->where('status', 'prepared')->get();
        abort_if($rows->isEmpty(), 409, 'Distribusi yang sudah dikirim tidak bisa dibatalkan.');
        DB::transaction(function () use ($rows) {
            foreach ($rows as $r) {
                StockService::receive(null, $r->item_id, (float) $r->qty, $r->batch_no, $r->expiry, 'distribution_cancel', 'distribution', $r->dist_no);
                $r->update(['status' => 'cancelled']);
            }
        });
    }

    /** Kiriman dalam perjalanan lebih dari 3 hari. */
    public static function isLate($dist): bool
    {
        return $dist->status === 'sent' && $dist->shipped_at && substr((string) $dist->shipped_at, 0, 10) <= now()->subDays(self::LATE_DAYS)->toDateString();
    }

    // ---------- Permintaan outlet ----------

    /** Setujui: kirim penuh atau sebagian. Mengembalikan pesan untuk ditampilkan. */
    public static function approveRequest($req): string
    {
        abort_unless(in_array($req->status, ['requested', 'partial'], true), 409, 'Permintaan sudah diproses.');
        $already = (float) $req->fulfilled_qty;
        $need = round((float) $req->qty - $already, 2);
        [, $sent] = self::prepare($req->outlet_id, $req->item_id, $need, 'Memenuhi permintaan outlet', true, ['request_id' => $req->id]);
        $total = round($already + $sent, 2);
        $rest = round((float) $req->qty - $total, 2);
        $req->update(['fulfilled_qty' => $total, 'status' => $rest > 0.0001 ? 'partial' : 'fulfilled']);

        return $rest > 0.0001
            ? 'Stok tersedia '.self::fmt($sent).'; dikirim sebagian, sisa '.self::fmt($rest).' menunggu stok.'
            : 'Permintaan disetujui; distribusi disiapkan.';
    }

    public static function rejectRequest($req, string $reason): void
    {
        abort_unless($req->status === 'requested', 409, 'Permintaan sudah diproses.');
        $req->update(['status' => 'rejected', 'reject_reason' => $reason]);
    }

    // ---------- Selisih penerimaan ----------

    /** Kekurangan yang belum masuk stok jual outlet (hilang + rusak). */
    public static function shortfall($dist): float
    {
        return round((float) $dist->qty - ((float) $dist->received_qty - (float) $dist->damaged_qty), 2);
    }

    /** Kirim ulang / hilang dalam pengiriman / salah hitung pusat. */
    public static function resolveDiff($dist, string $action, User $by): string
    {
        abort_unless($dist->status === 'received_diff', 409, 'Distribusi tidak memiliki selisih terbuka.');
        $short = self::shortfall($dist);
        abort_unless($short > 0, 409, 'Tidak ada kekurangan untuk diselesaikan.');
        $msg = DB::transaction(function () use ($dist, $action, $by, $short) {
            switch ($action) {
                case 'resend':
                    [$no] = self::prepare($dist->outlet_id, $dist->item_id, $short, "Kirim ulang selisih {$dist->dist_no}");
                    $note = "Kirim ulang {$no}";
                    break;
                case 'lost':
                    $id = self::requestAdjustment(['item_id' => $dist->item_id, 'batch_no' => $dist->batch_no, 'qty' => -$short, 'reason' => "Hilang dalam pengiriman {$dist->dist_no}"], $by, 'transit_loss', $dist->id);
                    $note = 'Hilang dalam pengiriman · penyesuaian '.DB::table('stock_adjustments')->where('id', $id)->value('number').' menunggu persetujuan';
                    break;
                case 'miscount':
                    self::assertNotFrozen();
                    StockService::receive(null, $dist->item_id, $short, $dist->batch_no, $dist->expiry, 'adjustment_in', 'distribution', $dist->dist_no, 'Salah hitung pusat');
                    $note = 'Salah hitung pusat · stok dikembalikan';
                    break;
                default:
                    abort(422, 'Pilihan penyelesaian tidak dikenal.');
            }
            $dist->update(['status' => 'diff_resolved', 'resolution' => $note]);

            return $note;
        });

        return 'Selisih selesai: '.$msg.'.';
    }

    // ---------- Transfer antar outlet ----------

    public static function requestTransfer(array $d, User $by): object
    {
        abort_if($d['outlet_id'] === $d['to_outlet_id'], 422, 'Outlet asal dan tujuan harus berbeda.');

        return Entity::for('stock_transfers')->newQuery()->create($d + [
            'transfer_no' => ProcurementService::nextNumber('MUT', 'e_stock_transfers', 'transfer_no'), 'status' => 'requested', 'requested_by' => (string) $by->id, 'is_active' => true,
        ]);
    }

    public static function approveTransfer($t, User $by, bool $approve = true): void
    {
        abort_unless($t->status === 'requested', 409, 'Transfer sudah diproses.');
        self::notSelf((int) $t->requested_by ?: null, $by);
        $t->update(['status' => $approve ? 'approved' : 'rejected', 'approved_by' => (string) $by->id]);
    }

    /** Langkah berikutnya: A kirim ke pusat → pusat terima → pusat kirim ke B (distribusi bertanda transfer). */
    public static function advanceTransfer($t): string
    {
        self::assertNotFrozen();

        return DB::transaction(function () use ($t) {
            switch ($t->status) {
                case 'approved':
                    $taken = StockService::issue($t->outlet_id, $t->item_id, (float) $t->qty, 'transfer_out', 'stock_transfer', $t->transfer_no, 'Mutasi ke Gudang Pusat');
                    $t->update(['status' => 'to_central', 'batches' => json_encode($taken)]);

                    return 'Outlet asal mengirim ke pusat.';
                case 'to_central':
                    foreach (json_decode((string) $t->batches, true) ?: [] as $b) {
                        StockService::receive(null, $t->item_id, (float) $b['qty'], $b['batch_no'], $b['expiry'], 'transfer_in', 'stock_transfer', $t->transfer_no, 'Mutasi dari outlet');
                    }
                    $t->update(['status' => 'at_central']);

                    return 'Pusat menerima barang mutasi.';
                case 'at_central':
                    foreach (json_decode((string) $t->batches, true) ?: [] as $b) {
                        StockService::issue(null, $t->item_id, (float) $b['qty'], 'distribution_out', 'distribution', $t->transfer_no, 'Transfer antar outlet', $b['batch_no']);
                        Entity::for('distributions')->newQuery()->create([
                            'dist_no' => $t->transfer_no, 'transfer_no' => $t->transfer_no, 'outlet_id' => $t->to_outlet_id, 'item_id' => $t->item_id, 'qty' => $b['qty'],
                            'batch_no' => $b['batch_no'], 'expiry' => $b['expiry'], 'status' => 'sent', 'shipped_at' => today()->toDateString(), 'notes' => 'Transfer dari outlet asal', 'is_active' => true,
                        ]);
                    }
                    $t->update(['status' => 'to_target']);

                    return 'Pusat mengirim ke outlet tujuan.';
                default:
                    abort(409, 'Transfer tidak bisa dilanjutkan.');
            }
        });
    }

    /** Dipanggil saat outlet menerima distribusi: tandai mutasi selesai. */
    public static function onDistributionReceived($dist): void
    {
        if ($dist->transfer_no) {
            Entity::for('stock_transfers')->newQuery()->where('transfer_no', $dist->transfer_no)->where('status', 'to_target')->update(['status' => 'done']);
        }
    }

    // ---------- Retur outlet & karantina ----------

    public static function acceptReturn($r): void
    {
        abort_unless($r->status === 'returned', 409, 'Retur sudah diproses.');
        self::assertNotFrozen();
        $expiry = DB::table('stock_movements')->where('item_id', $r->item_id)->where('batch_no', $r->batch_no)->whereNotNull('expiry')->value('expiry');
        DB::transaction(function () use ($r, $expiry) {
            StockService::receive(null, $r->item_id, (float) $r->qty, $r->batch_no, $expiry, 'return_in', 'stock_return', $r->id, $r->reason, self::QUARANTINE);
            $r->update(['status' => 'quarantine']);
        });
    }

    /** Masuk stok / retur ke supplier / musnah. */
    public static function decideReturn($r, string $decision, User $by): string
    {
        abort_unless($r->status === 'quarantine', 409, 'Retur tidak di karantina.');
        self::assertNotFrozen();

        return DB::transaction(function () use ($r, $decision, $by) {
            switch ($decision) {
                case 'restock':
                    $b = collect(StockService::batches(null, $r->item_id, self::QUARANTINE))->firstWhere('batch_no', $r->batch_no);
                    if ($b && $b['expiry'] && substr((string) $b['expiry'], 0, 10) < now()->toDateString()) {
                        self::fail('Batch sudah kedaluwarsa; pilih retur supplier atau musnah.');
                    }
                    StockService::issue(null, $r->item_id, (float) $r->qty, 'quarantine_out', 'stock_return', $r->id, 'Karantina → stok', $r->batch_no, self::QUARANTINE);
                    StockService::receive(null, $r->item_id, (float) $r->qty, $r->batch_no, $b['expiry'] ?? null, 'quarantine_in', 'stock_return', $r->id, 'Karantina → stok');
                    $r->update(['status' => 'restocked']);

                    return 'Barang masuk stok pusat.';
                case 'supplier':
                    ProcurementService::requestReturn(['item_id' => $r->item_id, 'batch_no' => $r->batch_no, 'qty' => $r->qty, 'reason' => 'Retur outlet: '.$r->reason, 'location' => self::QUARANTINE], $by);
                    $r->update(['status' => 'to_supplier']);

                    return 'Retur ke supplier diajukan ke Purchasing.';
                case 'disposal':
                    self::requestDisposal(['item_id' => $r->item_id, 'batch_no' => $r->batch_no, 'qty' => $r->qty, 'reason' => 'Retur outlet: '.$r->reason, 'location' => self::QUARANTINE, 'return_id' => $r->id], $by);
                    $r->update(['status' => 'to_disposal']);

                    return 'Pemusnahan diajukan ke Owner.';
                default:
                    abort(422, 'Keputusan tidak dikenal.');
            }
        });
    }

    // ---------- Pemusnahan ----------

    public static function requestDisposal(array $d, User $by): string
    {
        $loc = $d['location'] ?? null;
        $b = collect(StockService::batches(null, $d['item_id'], $loc))->firstWhere('batch_no', $d['batch_no']);
        if (! $b || $b['qty'] + 0.0001 < (float) $d['qty']) {
            self::fail("Jumlah melebihi stok batch {$d['batch_no']}.", 'qty');
        }
        if ($loc === null && (! $b['expiry'] || substr((string) $b['expiry'], 0, 10) >= now()->toDateString())) {
            self::fail('Hanya batch kedaluwarsa atau barang karantina yang bisa dimusnahkan.', 'batch_no');
        }
        $id = (string) Str::uuid();
        DB::table('disposals')->insert(['id' => $id, 'number' => ProcurementService::nextNumber('MSN', 'disposals', 'number'), 'item_id' => $d['item_id'], 'batch_no' => $d['batch_no'],
            'qty' => $d['qty'], 'location' => $loc, 'reason' => $d['reason'], 'return_id' => $d['return_id'] ?? null, 'status' => 'pending',
            'value' => round((float) $d['qty'] * self::unitCost($d['item_id'], $d['batch_no']), 2), 'requested_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public static function decideDisposal(object $d, User $by, bool $approve): void
    {
        abort_unless($d->status === 'pending', 409, 'Pemusnahan sudah diputuskan.');
        self::notSelf((int) $d->requested_by, $by);
        DB::table('disposals')->where('id', $d->id)->update(['status' => $approve ? 'approved' : 'rejected', 'approved_by' => $by->id, 'updated_at' => now()]);
        FinanceOps::audit('disposals', $d->id, $approve ? 'approved' : 'rejected');
    }

    /** Selesai hanya dengan berita acara: stok keluar tipe disposal, nilai dibebankan. */
    public static function completeDisposal(object $d, array $ba): void
    {
        abort_unless($d->status === 'approved', 409, 'Pemusnahan belum disetujui Owner.');
        if (blank($ba['ba_file'] ?? null)) {
            self::fail(self::BA_REQUIRED, 'ba_file');
        }
        self::assertNotFrozen();
        DB::transaction(function () use ($d, $ba) {
            StockService::issue(null, $d->item_id, (float) $d->qty, 'disposal', 'disposal', $d->number, $d->reason, $d->batch_no, $d->location);
            DB::table('disposals')->where('id', $d->id)->update(['status' => 'done', 'ba_file' => $ba['ba_file'], 'ba_date' => $ba['ba_date'], 'witnesses' => $ba['witnesses'], 'method' => $ba['method'], 'updated_at' => now()]);
            self::journal($d->number, 'Pemusnahan persediaan '.$d->number, -(float) $d->value);
        });
    }

    // ---------- Penyesuaian ----------

    public static function requestAdjustment(array $d, User $by, string $source = 'manual', ?string $ref = null): string
    {
        $qty = round((float) $d['qty'], 2);
        abort_if(abs($qty) < 0.0001, 422, 'Jumlah penyesuaian tidak boleh 0.');
        if ($qty < 0 && $source === 'manual') {
            $b = collect(StockService::batches(null, $d['item_id']))->firstWhere('batch_no', $d['batch_no']);
            if (! $b || $b['qty'] + 0.0001 < abs($qty)) {
                self::fail("Jumlah melebihi stok batch {$d['batch_no']}.", 'qty');
            }
        }
        $expiry = $d['expiry'] ?? DB::table('stock_movements')->where('item_id', $d['item_id'])->where('batch_no', $d['batch_no'])->whereNotNull('expiry')->value('expiry');
        $id = (string) Str::uuid();
        DB::table('stock_adjustments')->insert(['id' => $id, 'number' => ProcurementService::nextNumber('ADJ', 'stock_adjustments', 'number'), 'source' => $source, 'item_id' => $d['item_id'],
            'batch_no' => $d['batch_no'] ?? null, 'expiry' => $expiry ? substr((string) $expiry, 0, 10) : null, 'qty' => $qty, 'value' => round($qty * self::unitCost($d['item_id'], $d['batch_no'] ?? null), 2),
            'reason' => $d['reason'], 'ref_id' => $ref, 'status' => $source === 'opname' ? 'approved' : 'pending', 'requested_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public static function decideAdjustment(object $a, User $by, bool $approve): void
    {
        abort_unless($a->status === 'pending', 409, 'Penyesuaian sudah diputuskan.');
        self::notSelf((int) $a->requested_by, $by);
        if ($approve && $a->source !== 'transit_loss') {
            self::assertNotFrozen();
        }
        DB::transaction(function () use ($a, $by, $approve) {
            if ($approve) {
                self::applyAdjustment($a);
            }
            DB::table('stock_adjustments')->where('id', $a->id)->update(['status' => $approve ? 'approved' : 'rejected', 'approved_by' => $by->id, 'updated_at' => now()]);
            FinanceOps::audit('stock_adjustments', $a->id, $approve ? 'approved' : 'rejected');
        });
    }

    /** Baris ledger baru (tidak ada edit/hapus). Hilang dalam pengiriman: stok sudah keluar, hanya dibebankan. */
    private static function applyAdjustment(object $a): void
    {
        $qty = (float) $a->qty;
        if ($a->source !== 'transit_loss') {
            $qty > 0
                ? StockService::receive(null, $a->item_id, $qty, $a->batch_no, $a->expiry, 'adjustment_in', 'stock_adjustment', $a->number, $a->reason)
                : StockService::issue(null, $a->item_id, abs($qty), 'adjustment_out', 'stock_adjustment', $a->number, $a->reason, $a->batch_no);
        }
        self::journal($a->number, 'Penyesuaian persediaan '.$a->number, (float) $a->value);
    }

    /** PT-10 [asumsi]: nilai kurang = Beban Persediaan / Persediaan; nilai lebih kebalikannya. */
    private static function journal(string $no, string $desc, float $value): void
    {
        if (abs($value) < 0.01 || ! \Illuminate\Support\Facades\Schema::hasTable('e_accounts')) {
            return;
        }
        $coa = AutoJournal::ensureCoa();
        $value < 0
            ? AutoJournal::post($no, today()->toDateString(), $desc, $coa[self::EXPENSE_ACCOUNT], $coa['1301'], abs($value))
            : AutoJournal::post($no, today()->toDateString(), $desc, $coa['1301'], $coa[self::EXPENSE_ACCOUNT], $value);
    }

    // ---------- Stok opname pusat ----------

    public static function startOpname(User $by): string
    {
        self::assertNotFrozen();
        $lines = [];
        foreach (Entity::for('items')->newQuery()->orderBy('name')->get() as $i) {
            foreach (StockService::batches(null, $i->id) as $b) {
                $lines[] = ['item_id' => $i->id, 'name' => $i->name, 'batch_no' => $b['batch_no'], 'expiry' => $b['expiry'], 'system' => $b['qty'], 'actual' => null];
            }
        }
        $id = (string) Str::uuid();
        DB::table('warehouse_opnames')->insert(['id' => $id, 'number' => ProcurementService::nextNumber('OPN', 'warehouse_opnames', 'number'), 'status' => 'counting', 'lines' => json_encode($lines),
            'started_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** Simpan hitungan; $finish = Selesai hitung → menunggu persetujuan (gudang tetap beku). */
    public static function count(object $op, array $actual, User $by, bool $finish): void
    {
        abort_unless($op->status === 'counting', 409, 'Opname tidak dalam tahap hitung.');
        $lines = collect(json_decode($op->lines, true))->map(function ($l, $k) use ($actual) {
            if (array_key_exists($k, $actual) && $actual[$k] !== null && $actual[$k] !== '') {
                $l['actual'] = round((float) $actual[$k], 2);
            }

            return $l;
        })->all();
        if ($finish && collect($lines)->contains(fn ($l) => $l['actual'] === null)) {
            self::fail('Isi jumlah fisik untuk semua batch sebelum selesai hitung.', 'actual');
        }
        DB::table('warehouse_opnames')->where('id', $op->id)->update(['lines' => json_encode($lines), 'updated_at' => now()] + ($finish ? ['status' => 'pending', 'finished_by' => $by->id, 'finished_at' => now()] : []));
    }

    public static function differences(object $op): array
    {
        return collect(json_decode($op->lines, true))->filter(fn ($l) => $l['actual'] !== null && abs($l['actual'] - $l['system']) > 0.0001)
            ->map(fn ($l) => $l + ['diff' => round($l['actual'] - $l['system'], 2)])->values()->all();
    }

    /** Disetujui → selisih jadi penyesuaian per batch, gudang dibuka. Ditolak → hitung ulang. */
    public static function decideOpname(object $op, User $by, bool $approve, ?string $reason = null): void
    {
        abort_unless($op->status === 'pending', 409, 'Opname tidak menunggu persetujuan.');
        if (in_array($by->id, array_filter([(int) $op->started_by, (int) $op->finished_by]), true)) {
            self::fail(self::SELF_APPROVE, 'approve');
        }
        DB::transaction(function () use ($op, $by, $approve, $reason) {
            if ($approve) {
                foreach (self::differences($op) as $l) {
                    $id = self::requestAdjustment(['item_id' => $l['item_id'], 'batch_no' => $l['batch_no'], 'expiry' => $l['expiry'], 'qty' => $l['diff'], 'reason' => 'Selisih opname '.$op->number], $by, 'opname', $op->id);
                    self::applyAdjustment(DB::table('stock_adjustments')->where('id', $id)->first());
                }
                DB::table('warehouse_opnames')->where('id', $op->id)->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('warehouse_opnames')->where('id', $op->id)->update(['status' => 'counting', 'reject_reason' => $reason, 'updated_at' => now()]);
            }
            FinanceOps::audit('warehouse_opnames', $op->id, $approve ? 'approved' : 'rejected', ['reason' => $reason]);
        });
    }

    // ---------- Dashboard ----------

    /** Batch pusat yang kedaluwarsa dalam 90 hari (red = sisa < 30 hari). */
    public static function expiring(): array
    {
        $warn = now()->addDays(self::WARN_DAYS)->toDateString();
        $red = now()->addDays(self::MIN_SHIP_DAYS)->toDateString();
        $out = [];
        foreach (Entity::for('items')->newQuery()->orderBy('name')->get() as $i) {
            foreach (StockService::batches(null, $i->id) as $b) {
                $ed = substr((string) $b['expiry'], 0, 10);
                if ($b['expiry'] && $ed <= $warn) {
                    $out[] = ['item' => $i->name, 'batch_no' => $b['batch_no'], 'expiry' => $ed, 'qty' => $b['qty'], 'red' => $ed < $red];
                }
            }
        }

        return $out;
    }

    public static function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}
