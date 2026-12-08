<?php

namespace App\Core\Procurement;

use App\Core\Finance\AutoJournal;
use App\Core\Finance\FinanceOps;
use App\Core\Inventory\StockService;
use App\Core\Reporting\OwnerDashboard;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Spec Purchasing: PR → PO (harga kontrak) → persetujuan (< batas langsung; ≥ batas Finance lalu Owner; harga di luar kontrak Finance)
 * → kirim → terima Gudang Pusat (harus sama dengan PO) → hutang otomatis. Retur memotong hutang.
 */
class ProcurementService
{
    public const STATUS = ['draft' => 'Draf', 'pending_finance' => 'Menunggu Finance', 'pending_owner' => 'Menunggu Owner', 'approved' => 'Disetujui',
        'ordered' => 'Dipesan', 'received' => 'Diterima', 'cancelled' => 'Batal'];

    public static function limit(): float
    {
        return (float) config('erp.procurement.po_approval_limit', 10_000_000);
    }

    /** Harga kontrak yang berlaku hari ini untuk supplier × barang. */
    public static function contractPrice(?string $supplierId, ?string $itemId, ?string $date = null): ?float
    {
        if (! $supplierId || ! $itemId) {
            return null;
        }
        $date ??= today()->toDateString();
        $v = DB::table('e_supplier_prices')->where('supplier_id', $supplierId)->where('item_id', $itemId)->where('is_active', true)
            ->where('valid_from', '<=', $date)->where('valid_to', '>=', $date)->orderByDesc('valid_from')->value('price');

        return $v === null ? null : (float) $v;
    }

    /** Supplier utama barang: kontrak aktif dengan harga terendah. */
    public static function mainSupplier(string $itemId): ?string
    {
        $today = today()->toDateString();

        return DB::table('e_supplier_prices')->where('item_id', $itemId)->where('is_active', true)->where('valid_from', '<=', $today)->where('valid_to', '>=', $today)
            ->orderBy('price')->value('supplier_id');
    }

    public static function nextNumber(string $prefix, string $table, string $column): string
    {
        $base = $prefix.'-'.now()->format('ymd').'-';
        $n = DB::table($table)->where($column, 'like', $base.'%')->count() + 1;
        while (DB::table($table)->where($column, $base.str_pad((string) $n, 3, '0', STR_PAD_LEFT))->exists()) {
            $n++;
        }

        return $base.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Buat draf PO. $lines: [['item_id'?, 'description'?, 'qty', 'unit_price'?, 'request_id'?]]. Harga kosong = harga kontrak.
     */
    public static function createPo(string $supplierId, array $lines, ?User $by, string $source = 'manual', ?string $notes = null)
    {
        abort_if(empty($lines), 422, 'PO tanpa barang.');

        return DB::transaction(function () use ($supplierId, $lines, $by, $source, $notes) {
            $po = Entity::for('purchase_orders')->newQuery()->create(['po_no' => self::nextNumber('PO', 'e_purchase_orders', 'po_no'), 'supplier_id' => $supplierId,
                'order_date' => today()->toDateString(), 'status' => 'draft', 'total' => 0, 'source' => $source, 'notes' => $notes, 'created_by' => $by ? (string) $by->id : null, 'is_active' => true]);
            foreach ($lines as $l) {
                self::addLine($po, $l);
            }
            self::refresh($po);
            foreach (collect($lines)->pluck('request_id')->filter() as $rid) {
                DB::table('purchase_requests')->where('id', $rid)->update(['status' => 'diproses', 'po_id' => $po->id, 'updated_at' => now()]);
            }

            return $po->fresh();
        });
    }

    private static function addLine($po, array $l): void
    {
        $contract = self::contractPrice($po->supplier_id, $l['item_id'] ?? null);
        $price = isset($l['unit_price']) && $l['unit_price'] !== '' && $l['unit_price'] !== null ? (float) $l['unit_price'] : ($contract ?? 0.0);
        Entity::for('po_items')->newQuery()->create(['po_id' => $po->id, 'item_id' => $l['item_id'] ?? null, 'description' => $l['description'] ?? null,
            'qty' => (float) $l['qty'], 'unit_price' => $price, 'contract_price' => $contract, 'off_contract' => $contract === null || round($contract, 2) !== round($price, 2),
            'request_id' => $l['request_id'] ?? null, 'is_active' => true]);
    }

    /** Total dan tanda harga di luar kontrak dihitung ulang dari baris. */
    public static function refresh($po): void
    {
        $lines = DB::table('e_po_items')->where('po_id', $po->id)->get();
        $po->update(['total' => round($lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_price), 2), 'off_contract' => $lines->contains(fn ($l) => (bool) $l->off_contract)]);
    }

    /** Ubah harga / jumlah baris: hanya saat Draf (§4.2 langkah 7). Percobaan setelah terkunci dicatat di audit. */
    public static function updateLine($po, string $lineId, array $data, User $by): void
    {
        if ($po->status !== 'draft') {
            FinanceOps::audit('purchase_orders', (string) $po->id, 'locked_edit_attempt', ['line' => $lineId, 'data' => $data, 'status' => $po->status]);
            abort(403, 'PO yang sudah disetujui tidak dapat diubah. Batalkan dan buat PO baru.');
        }
        $line = Entity::for('po_items')->newQuery()->where('po_id', $po->id)->findOrFail($lineId);
        $price = array_key_exists('unit_price', $data) ? (float) $data['unit_price'] : (float) $line->unit_price;
        $contract = self::contractPrice($po->supplier_id, $line->item_id);
        $line->update(['qty' => array_key_exists('qty', $data) ? (float) $data['qty'] : $line->qty, 'unit_price' => $price, 'contract_price' => $contract,
            'off_contract' => $contract === null || round($contract, 2) !== round($price, 2)]);
        self::refresh($po);
        FinanceOps::audit('purchase_orders', (string) $po->id, 'line_updated', ['line' => $lineId] + $data);
    }

    /** Ajukan: tentukan jalur persetujuan (keputusan 1 dan 9). */
    public static function submit($po, User $by): string
    {
        abort_unless($po->status === 'draft', 409, 'Hanya PO Draf yang bisa diajukan.');
        self::refresh($po);
        $po->refresh();
        abort_if((float) $po->total <= 0, 422, 'PO tanpa nilai tidak dapat diajukan.');
        $big = (float) $po->total >= self::limit();
        $status = ($big || $po->off_contract) ? 'pending_finance' : 'approved';
        $po->update(['status' => $status, 'reject_reason' => null, 'created_by' => $po->created_by ?: (string) $by->id]);
        FinanceOps::audit('purchase_orders', (string) $po->id, 'submitted', ['total' => $po->total, 'status' => $status]);
        if ($status === 'approved') {
            return 'PO disetujui otomatis dan siap dikirim ke supplier.';
        }
        $off = DB::table('e_po_items')->where('po_id', $po->id)->where('off_contract', true)->get();
        $names = Entity::for('items')->newQuery()->pluck('name', 'id');

        return $off->isNotEmpty() && ! $big
            ? 'Harga '.$off->map(fn ($l) => $names[$l->item_id] ?? $l->description)->implode(', ').' berbeda dari kontrak. PO perlu persetujuan Finance.'
            : 'PO menunggu persetujuan Finance'.($big ? ', lalu Owner.' : '.');
    }

    /** Finance (tahap 1) atau Owner (tahap 2). Tolak = kembali ke Draf dengan alasan. */
    public static function decide($po, User $by, bool $approve, ?string $reason = null): void
    {
        $stage = match ($po->status) {
            'pending_finance' => 'finance',
            'pending_owner' => 'owner',
            default => abort(409, 'PO tidak sedang menunggu persetujuan.'),
        };
        abort_unless($by->can($stage === 'finance' ? 'procurement.approve.finance' : 'procurement.approve.owner'), 403);
        abort_if((string) $po->created_by === (string) $by->id, 403, 'Anda tidak dapat menyetujui PO yang Anda buat sendiri.');
        if (! $approve) {
            if (trim((string) $reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Isi alasan penolakan.']);
            }
            $po->update(['status' => 'draft', 'reject_reason' => trim($reason), 'finance_by' => null, 'owner_by' => null]);
            FinanceOps::audit('purchase_orders', (string) $po->id, "rejected_$stage", ['reason' => $reason]);

            return;
        }
        if ($stage === 'finance') {
            $po->update(['finance_by' => (string) $by->id, 'status' => (float) $po->total >= self::limit() ? 'pending_owner' : 'approved']);
        } else {
            $po->update(['owner_by' => (string) $by->id, 'status' => 'approved']);
        }
        FinanceOps::audit('purchase_orders', (string) $po->id, "approved_$stage", ['status' => $po->status]);
    }

    public static function send($po): void
    {
        if ($po->status !== 'approved') {
            throw ValidationException::withMessages(['po' => 'PO belum disetujui dan tidak dapat dikirim ke supplier.']);
        }
        $po->update(['status' => 'ordered', 'sent_at' => today()->toDateString()]);
        FinanceOps::audit('purchase_orders', (string) $po->id, 'sent');
    }

    public static function cancel($po, string $reason): void
    {
        abort_if(in_array($po->status, ['received', 'cancelled'], true), 409, 'PO yang sudah diterima atau batal tidak dapat dibatalkan.');
        DB::transaction(function () use ($po, $reason) {
            $po->update(['status' => 'cancelled', 'notes' => trim(($po->notes ? $po->notes."\n" : '').'Batal: '.$reason)]);
            DB::table('purchase_requests')->where('po_id', $po->id)->update(['status' => 'diajukan', 'po_id' => null, 'updated_at' => now()]);
        });
        FinanceOps::audit('purchase_orders', (string) $po->id, 'cancelled', ['reason' => $reason]);
    }

    /**
     * Penerimaan Gudang Pusat (keputusan 6, PT-1): jumlah dan harga tiap baris harus sama dengan PO, kalau tidak seluruh penerimaan ditolak.
     * $input[lineId] = ['qty', 'unit_price', 'batch_no', 'expiry'].
     */
    public static function receive($po, array $input, ?string $invoiceNo, User $by): void
    {
        abort_unless($po->status === 'ordered', 409, 'PO tidak dalam status Dipesan.');
        \App\Core\Inventory\WarehouseService::assertNotFrozen(); // Spec Gudang Pusat §4.1
        $lines = Entity::for('po_items')->newQuery()->where('po_id', $po->id)->get();
        $bad = $lines->filter(function ($l) use ($input) {
            $in = $input[$l->id] ?? [];

            return round((float) ($in['qty'] ?? -1), 2) !== round((float) $l->qty, 2)
                || round((float) ($in['unit_price'] ?? $l->unit_price), 2) !== round((float) $l->unit_price, 2);
        });
        if ($bad->isNotEmpty()) {
            DB::table('po_receipts')->insert(['po_id' => $po->id, 'result' => 'rejected', 'detail' => json_encode($input), 'user_id' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
            FinanceOps::audit('purchase_orders', (string) $po->id, 'receipt_rejected', ['lines' => $bad->pluck('id')]);
            throw ValidationException::withMessages(['lines' => 'Jumlah atau harga tidak sama dengan PO. Penerimaan ditolak.']);
        }
        foreach ($lines as $l) {
            if ($l->item_id && (empty($input[$l->id]['batch_no']) || empty($input[$l->id]['expiry']))) {
                throw ValidationException::withMessages(['lines' => 'Batch dan tanggal kedaluwarsa wajib untuk setiap barang yang diterima.']);
            }
        }
        DB::transaction(function () use ($po, $lines, $input, $invoiceNo, $by) {
            foreach ($lines as $l) {
                if ($l->item_id) { // non-medis tanpa barang master tidak masuk stok
                    StockService::receive(null, $l->item_id, (float) $l->qty, $input[$l->id]['batch_no'], $input[$l->id]['expiry'], 'receipt_supplier', 'purchase_order', $po->po_no);
                }
            }
            $po->update(['status' => 'received', 'received_at' => today()->toDateString(), 'invoice_no' => $invoiceNo,
                'total' => round($lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_price), 2)]);
            DB::table('po_receipts')->insert(['po_id' => $po->id, 'result' => 'accepted', 'detail' => null, 'user_id' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
            self::payableFor($po->fresh()); // K4: hutang langsung terbentuk
        });
        FinanceOps::audit('purchase_orders', (string) $po->id, 'received', ['invoice_no' => $invoiceNo]);
    }

    /** Hutang (C15) + jurnal persediaan/utang usaha. Idempotent per PO. */
    public static function payableFor($po): void
    {
        if ((float) $po->total <= 0 || DB::table('payables')->where('po_id', $po->id)->exists()) {
            return;
        }
        $coa = AutoJournal::ensureCoa();
        $supplier = Entity::for('suppliers')->newQuery()->find($po->supplier_id);
        $date = $po->received_at ? (string) $po->received_at : substr((string) $po->updated_at, 0, 10);
        $days = (int) preg_replace('/\D/', '', (string) $supplier?->payment_terms) ?: 30;
        DB::table('payables')->insert(['id' => (string) Str::uuid(), 'po_id' => $po->id, 'number' => $po->po_no, 'supplier_id' => $po->supplier_id, 'supplier_name' => $supplier?->name,
            'amount' => $po->total, 'invoice_date' => $date, 'due_date' => Carbon::parse($date)->addDays($days)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        if (! AutoJournal::has('AP-'.$po->id)) {
            AutoJournal::post('AP-'.$po->id, $date, "Barang diterima gudang pusat, PO {$po->po_no}", $coa['1301'], $coa['2101'], (float) $po->total);
        }
        \App\Core\Integration\Handoffs::refresh(); // Spec Integrasi H7: serah terima ke Finance di transaksi yang sama
    }

    // ---------- Permintaan pembelian (PR) ----------

    public static function request(array $d, User $by, string $source): string
    {
        $id = (string) Str::uuid();
        DB::table('purchase_requests')->insert(['id' => $id, 'number' => self::nextNumber('PR', 'purchase_requests', 'number'), 'source' => $source,
            'item_id' => $d['item_id'] ?? null, 'description' => $d['description'] ?? null, 'qty' => $d['qty'], 'reason' => $d['reason'] ?? null,
            'needed_by' => $d['needed_by'] ?? null, 'status' => 'diajukan', 'requested_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    // ---------- Retur ke supplier ----------

    public static function requestReturn(array $d, User $by): string
    {
        $loc = $d['location'] ?? null; // Spec Gudang Pusat §14: retur supplier boleh berasal dari karantina
        $batch = collect(StockService::batches(null, $d['item_id'], $loc))->firstWhere('batch_no', $d['batch_no']);
        if (! $batch || (float) $batch['qty'] < (float) $d['qty']) {
            throw ValidationException::withMessages(['qty' => "Jumlah retur melebihi stok batch {$d['batch_no']}."]);
        }
        // PO asal batch: dari pergerakan stok penerimaan supplier.
        $poNo = DB::table('stock_movements')->whereNull('outlet_id')->where('item_id', $d['item_id'])->where('batch_no', $d['batch_no'])->where('ref_type', 'purchase_order')->value('ref_id');
        $po = $poNo ? DB::table('e_purchase_orders')->where('po_no', $poNo)->first() : null;
        $price = $po ? (float) DB::table('e_po_items')->where('po_id', $po->id)->where('item_id', $d['item_id'])->value('unit_price') : 0.0;
        $id = (string) Str::uuid();
        DB::table('supplier_returns')->insert(['id' => $id, 'number' => self::nextNumber('RTS', 'supplier_returns', 'number'), 'item_id' => $d['item_id'], 'batch_no' => $d['batch_no'],
            'qty' => $d['qty'], 'unit_price' => $price, 'reason' => $d['reason'], 'supplier_id' => $po?->supplier_id, 'po_id' => $po?->id, 'status' => 'diajukan',
            'requested_by' => $by->id, 'created_at' => now(), 'updated_at' => now()] + (\Illuminate\Support\Facades\Schema::hasColumn('supplier_returns', 'location') ? ['location' => $loc] : []));

        return $id;
    }

    /** Purchasing: diajukan → diproses → dikirim (stok pusat keluar) → dikonfirmasi (memotong hutang / piutang supplier). */
    public static function advanceReturn(string $id, User $by): string
    {
        $r = DB::table('supplier_returns')->where('id', $id)->first() ?? abort(404);
        $next = ['diajukan' => 'diproses', 'diproses' => 'dikirim', 'dikirim' => 'dikonfirmasi'][$r->status] ?? abort(409, 'Retur sudah selesai.');
        DB::transaction(function () use ($r, $next, $by) {
            $extra = [];
            if ($next === 'dikirim') {
                StockService::issue(null, $r->item_id, (float) $r->qty, 'return_supplier', 'supplier_return', $r->number, $r->reason, $r->batch_no, $r->location ?? null);
            }
            if ($next === 'dikonfirmasi') {
                $value = round((float) $r->qty * (float) $r->unit_price, 2);
                $payable = $r->po_id ? DB::table('payables')->where('po_id', $r->po_id)->first() : null;
                $rest = $payable ? max(0, (float) $payable->amount - (float) $payable->paid_amount) : 0.0;
                $cut = min($rest, $value);
                if ($cut > 0) {
                    DB::table('payables')->where('id', $payable->id)->update(['amount' => round((float) $payable->amount - $cut, 2), 'returned_amount' => round((float) $payable->returned_amount + $cut, 2), 'updated_at' => now()]);
                }
                $extra = ['payable_cut' => $cut, 'credit_amount' => round($value - $cut, 2)];
                if ($value > 0) {
                    $coa = AutoJournal::ensureCoa();
                    AutoJournal::post('RTS-'.$r->id, today()->toDateString(), "Retur ke supplier {$r->number}", $coa['2101'], $coa['1301'], $value);
                }
            }
            DB::table('supplier_returns')->where('id', $r->id)->update($extra + ['status' => $next, 'processed_by' => $by->id, 'updated_at' => now()]);
        });
        FinanceOps::audit('supplier_returns', $id, $next);

        return $next;
    }

    // ---------- Saran pengadaan (C42) ----------

    /** Total stok semua lokasi (pusat + outlet yang sudah tersinkron). */
    public static function totalStock(string $itemId): float
    {
        return (float) DB::table('stock_movements')->where('item_id', $itemId)->sum('qty');
    }

    public static function openPoQty(string $itemId): float
    {
        return (float) DB::table('e_po_items')->join('e_purchase_orders', 'e_purchase_orders.id', '=', 'e_po_items.po_id')
            ->where('e_po_items.item_id', $itemId)->whereNotIn('e_purchase_orders.status', ['received', 'cancelled'])->sum('e_po_items.qty');
    }

    /** Saran: stok < titik pesan ulang → jumlah = maks − stok − PO terbuka, dikelompokkan per supplier utama menjadi draf PO. */
    public static function suggestions(): array
    {
        $out = [];
        foreach (DB::table('e_stock_levels')->whereNull('outlet_id')->where('is_active', true)->get() as $lv) {
            $stock = self::totalStock($lv->item_id);
            $open = self::openPoQty($lv->item_id);
            $rop = (float) ($lv->reorder_point ?? $lv->min_qty ?? 0);
            if ($stock + $open >= $rop) {
                continue;
            }
            $qty = (float) $lv->max_qty - $stock - $open;
            if ($qty > 0) {
                $out[] = ['item_id' => $lv->item_id, 'qty' => $qty, 'stock' => $stock, 'open' => $open, 'reorder_point' => $rop, 'max' => (float) $lv->max_qty, 'supplier_id' => self::mainSupplier($lv->item_id)];
            }
        }

        return $out;
    }

    public static function runSuggestions(?User $by = null): int
    {
        $n = 0;
        foreach (collect(self::suggestions())->whereNotNull('supplier_id')->groupBy('supplier_id') as $supplierId => $rows) {
            self::createPo($supplierId, $rows->map(fn ($r) => ['item_id' => $r['item_id'], 'qty' => $r['qty']])->all(), null, 'suggestion', 'Draf otomatis dari saran pengadaan');
            $n++;
        }

        return $n;
    }

    public static function staleOutlets()
    {
        return OwnerDashboard::staleOutlets();
    }

    // ---------- Evaluasi supplier (PT-7: bobot sama, skor minimum 60) ----------

    public const MIN_SCORE = 60;

    public static function evaluation(string $from, string $to): array
    {
        $rows = [];
        foreach (Entity::for('suppliers')->newQuery()->orderBy('name')->get() as $s) {
            $pos = DB::table('e_purchase_orders')->where('supplier_id', $s->id)->whereBetween('order_date', [$from, $to])->get();
            $received = $pos->where('status', 'received');
            if ($pos->isEmpty()) {
                $rows[] = (object) ['supplier' => $s, 'pos' => 0, 'ontime' => null, 'rejected' => null, 'returns' => null, 'price' => null, 'score' => null];

                continue;
            }
            $lead = (int) ($s->lead_time_days ?: 0);
            $ontime = $received->isEmpty() ? null : 100 * $received->filter(fn ($p) => $p->sent_at && $p->received_at && Carbon::parse($p->received_at)->lte(Carbon::parse($p->sent_at)->addDays($lead)))->count() / $received->count();
            $att = DB::table('po_receipts')->whereIn('po_id', $pos->pluck('id'))->get();
            $rejected = $att->isEmpty() ? 0 : 100 * $att->where('result', 'rejected')->count() / $att->count();
            $value = (float) $received->sum('total');
            $ret = (float) DB::table('supplier_returns')->where('supplier_id', $s->id)->whereIn('po_id', $pos->pluck('id'))->sum(DB::raw('qty * unit_price'));
            $returns = $value > 0 ? 100 * $ret / $value : 0;
            $lines = DB::table('e_po_items')->whereIn('po_id', $pos->pluck('id'))->whereNotNull('contract_price')->where('contract_price', '>', 0)->get();
            $price = $lines->isEmpty() ? 0 : 100 * $lines->avg(fn ($l) => abs((float) $l->unit_price - (float) $l->contract_price) / (float) $l->contract_price);
            $parts = array_filter([$ontime, 100 - $rejected, max(0, 100 - $returns), max(0, 100 - $price)], fn ($v) => $v !== null);
            $rows[] = (object) ['supplier' => $s, 'pos' => $pos->count(), 'ontime' => $ontime, 'rejected' => $rejected, 'returns' => $returns, 'price' => $price,
                'score' => round(array_sum($parts) / count($parts), 1)];
        }

        return $rows;
    }
}
