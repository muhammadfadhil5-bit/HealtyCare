<?php

namespace App\Core\Pharmacy;

use App\Core\Billing\BillingService;
use App\Core\Inventory\StockService;
use App\Models\Consultation;
use App\Models\Dispensing;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Spec Farmasi Klinik: resep (K09) → validasi & penggantian oleh kasir (K30) → Antrian Farmasi setelah Lunas
 * → Siapkan, racik, etiket → Selesai Disiapkan (stok FEFO) → Serahkan (K19).
 */
class PharmacyService
{
    public const STATUS = ['awaiting_validation' => 'Menunggu validasi', 'queued' => 'Antri farmasi', 'preparing' => 'Disiapkan', 'ready' => 'Siap diserahkan',
        'dispensed' => 'Diserahkan', 'partially_returned' => 'Diserahkan (sebagian diretur)'];

    public const RACIK_FEE = 'RACIK';

    private static function fail(array $e): never
    {
        throw ValidationException::withMessages($e);
    }

    /** Stok yang bisa keluar dari depo (batch kedaluwarsa tidak dihitung). */
    public static function available(string $outletId, ?string $itemId): float
    {
        return $itemId ? StockService::available($outletId, $itemId) : 0.0;
    }

    public static function stockFlag(float $stock, float $need): string
    {
        return $stock <= 0 ? 'Stok kosong' : ($stock + 0.0001 < $need ? 'Stok kurang' : 'Stok cukup');
    }

    private static function item(?string $id, ?string $name = null)
    {
        $q = Entity::for('items')->newQuery()->where('is_active', true);
        if ($id && ($i = (clone $q)->find($id))) {
            return $i;
        }

        return $name ? (clone $q)->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->first() : null;
    }

    /** Selesai Periksa (F1): resep terkirim, obat masuk tagihan, biaya racik per racikan. */
    public static function fromConsultation(Visit $visit, Consultation $c, Invoice $invoice): ?Dispensing
    {
        $rx = $c->prescriptions ?? [];
        if (! $rx || Dispensing::where('visit_id', $visit->id)->exists()) {
            return Dispensing::where('visit_id', $visit->id)->first();
        }
        $lines = [];
        foreach ($rx as $r) {
            if (! empty($r['components'])) {
                $count = max(1, (int) ($r['qty'] ?? 1));
                $comps = [];
                foreach ($r['components'] as $cp) {
                    $it = self::item($cp['item_id'] ?? null, $cp['drug_name'] ?? null);
                    $comps[] = ['item_id' => $it?->id, 'drug_name' => $cp['drug_name'] ?? $it?->name, 'item_name' => $it?->name ?? ($cp['drug_name'] ?? ''),
                        'qty_per' => (float) $cp['qty'], 'total' => round((float) $cp['qty'] * $count, 2), 'price' => (float) ($it?->price_sell ?? 0)];
                }
                $lines[] = ['type' => 'compound', 'drug_name' => $r['drug_name'], 'item_name' => $r['drug_name'], 'qty' => $count, 'unit' => $r['unit'] ?? 'bungkus',
                    'instruction' => $r['instruction'] ?? '', 'components' => $comps, 'status' => 'active'];
            } else {
                $it = self::item($r['item_id'] ?? null, $r['drug_name'] ?? null);
                $lines[] = ['type' => 'drug', 'drug_name' => $r['drug_name'], 'item_id' => $it?->id, 'item_name' => $it?->name ?? $r['drug_name'], 'qty' => (float) ($r['qty'] ?? 1),
                    'unit' => $r['unit'] ?? $it?->unit, 'instruction' => $r['instruction'] ?? ($r['dosage'] ?? ''), 'price' => (float) ($it?->price_sell ?? 0), 'status' => 'active'];
            }
        }
        $igd = $visit->poli === 'igd';

        return DB::transaction(function () use ($visit, $invoice, $lines, $igd) {
            foreach ($lines as &$l) {
                if ($l['type'] === 'drug' && $l['item_id']) {
                    $l['invoice_item_id'] = self::bill($invoice, 'Obat: '.$l['item_name'], $l['qty'], $l['price'], $l['item_id']);
                } elseif ($l['type'] === 'compound') {
                    foreach ($l['components'] as &$cp) {
                        if ($cp['item_id']) $cp['invoice_item_id'] = self::bill($invoice, "Obat racikan ({$l['drug_name']}): {$cp['item_name']}", $cp['total'], $cp['price'], $cp['item_id']);
                    }
                    unset($cp);
                    if ($fee = Tariff::where('code', self::RACIK_FEE)->where('is_active', true)->first()) { // biaya racik sekali per resep racikan, bukan per bungkus (keputusan user)
                        BillingService::addItem($invoice, $fee->id, "{$fee->name} ({$l['drug_name']})", 1, (float) $fee->price, 'layanan', $fee->code);
                    }
                }
            }
            unset($l);
            BillingService::recalc($invoice);
            $d = Dispensing::create(['outlet_id' => $visit->outlet_id, 'visit_id' => $visit->id, 'lines' => $lines, 'original_lines' => $lines,
                // IGD: tangani dulu, bayar akhir → langsung Antri farmasi (bagian 13).
                'status' => $igd ? 'queued' : 'awaiting_validation', 'queued_at' => $igd ? now() : null,
                'total' => collect($lines)->sum(fn ($l) => $l['type'] === 'drug' ? $l['qty'] * $l['price'] : collect($l['components'])->sum(fn ($c) => $c['total'] * $c['price']))]);
            self::sync($invoice->fresh());

            return $d->fresh();
        });
    }

    private static function bill(Invoice $invoice, string $desc, float $qty, float $price, string $itemId): string
    {
        BillingService::addItem($invoice, null, $desc, (int) ceil($qty), $price, 'obat', Entity::for('items')->newQuery()->find($itemId)?->code);

        return $invoice->items()->latest('created_at')->latest('id')->value('id');
    }

    /** Tagihan Lunas (atau bagian pasien Rp0) → Antri farmasi (F5). */
    public static function sync(Invoice $invoice): void
    {
        if (! $invoice->visit_id || $invoice->status !== 'paid' || ! \Illuminate\Support\Facades\Schema::hasColumn('dispensings', 'queued_at')) {
            return;
        }
        Dispensing::where('visit_id', $invoice->visit_id)->where('status', 'awaiting_validation')->get()
            ->each(fn ($d) => $d->update(['status' => 'queued', 'queued_at' => now()]));
    }

    public static function isPaidOrIgd(Dispensing $d): bool
    {
        return $d->visit->poli === 'igd' || Invoice::where('visit_id', $d->visit_id)->value('status') === 'paid';
    }

    // ---- K30: validasi & penggantian oleh kasir ----

    /** Obat dengan kandungan sama (nama generik sama) dan stok cukup. */
    public static function equivalents(array $line, string $outletId): \Illuminate\Support\Collection
    {
        $cur = $line['item_id'] ? Entity::for('items')->newQuery()->find($line['item_id']) : null;
        $generic = trim((string) ($cur?->generic_name ?? ''));
        if ($generic === '') {
            return collect();
        }

        return Entity::for('items')->newQuery()->where('is_active', true)->where('category', 'obat')->where('id', '!=', $cur->id)
            ->whereRaw('lower(generic_name) = ?', [mb_strtolower($generic)])->orderBy('name')->get()
            ->filter(fn ($i) => self::available($outletId, $i->id) + 0.0001 >= (float) $line['qty'])->values();
    }

    /** Ganti Obat (F2 kandungan sama / F3 beda kandungan). */
    public static function substitute(Dispensing $d, int $index, array $in, User $cashier): void
    {
        abort_unless(in_array($cashier->role, ['cashier', 'outlet_admin', 'admin', 'owner'], true), 403, 'Penggantian obat hanya oleh kasir.'); // FA16
        // Selama farmasi belum "Selesai Disiapkan", stok belum keluar → penggantian masih boleh.
        abort_unless(in_array($d->status, ['awaiting_validation', 'queued', 'preparing'], true), 409, 'Resep sudah disiapkan farmasi. Penggantian tidak bisa lagi.');
        $lines = $d->lines;
        $line = $lines[$index] ?? abort(404);
        abort_unless($line['status'] === 'active' && in_array($line['type'], ['drug', 'compound'], true), 422, 'Baris ini tidak bisa diganti.');
        if ($line['type'] === 'compound') {
            self::substituteComponent($d, $index, (int) ($in['component'] ?? -1), $in, $cashier);

            return;
        }
        $new = Entity::for('items')->newQuery()->where('is_active', true)->find($in['item_id'] ?? null);
        $reason = trim((string) ($in['reason'] ?? ''));
        $e = [];
        if (! $new) $e['item_id'] = 'Pilih obat pengganti.';
        if ($reason === '') $e['reason'] = 'Isi alasan penggantian obat.';
        if ($e) self::fail($e);
        $same = self::equivalents($line, $d->outlet_id)->contains('id', $new->id);
        if (! $same) {
            $doctorOk = ! empty($in['doctor_id']) && (int) $in['doctor_id'] === (int) ($d->visit->consultation?->doctor_id ?? $d->visit->doctor_id);
            if (! $doctorOk || ! in_array($in['approval_method'] ?? '', ['telepon', 'langsung'], true) || empty($in['approved_at'])) {
                self::fail(['doctor_id' => 'Penggantian dengan kandungan berbeda wajib persetujuan dokter. Isi nama dokter, cara, dan jam persetujuan.']);
            }
        }
        if (self::available($d->outlet_id, $new->id) + 0.0001 < (float) $line['qty']) {
            self::fail(['item_id' => "Stok {$new->name} tidak cukup untuk jumlah ".rtrim(rtrim(number_format($line['qty'], 2, '.', ''), '0'), '.').'.']);
        }
        DB::transaction(function () use ($d, $index, $lines, $line, $new, $same, $reason, $in, $cashier) {
            $invoice = Invoice::where('visit_id', $d->visit_id)->firstOrFail();
            $sub = ['from_item_id' => $line['item_id'], 'from_name' => $line['item_name'], 'reason' => $reason, 'same' => $same, 'by' => $cashier->name, 'at' => now()->toDateTimeString()]
                + ($same ? [] : ['doctor_id' => (int) $in['doctor_id'], 'doctor_name' => User::find($in['doctor_id'])?->name, 'approval_method' => $in['approval_method'], 'approved_at' => $in['approved_at']]);
            $item = isset($line['invoice_item_id']) ? $invoice->items()->find($line['invoice_item_id']) : null;
            if ($same) {
                // Kandungan sama: harga untuk pasien tetap (Spec Kasir).
                $item?->update(['note' => "Diganti: {$new->name} (harga tetap)"]);
                $price = $line['price'];
            } else {
                // PT-3 [asumsi]: beda kandungan → harga mengikuti obat pengganti.
                if ($item) BillingService::addItem($invoice, null, 'Koreksi obat (diganti): '.$line['item_name'], (int) ceil($line['qty']), -1 * (float) $line['price'], 'obat', $item->code);
                $price = (float) $new->price_sell;
                $line['invoice_item_id'] = self::bill($invoice, 'Obat: '.$new->name, $line['qty'], $price, $new->id);
            }
            $lines[$index] = array_merge($line, ['item_id' => $new->id, 'item_name' => $new->name, 'price' => $price, 'unit' => $new->unit ?? $line['unit'],
                'substituted' => true, 'reason' => $reason, 'substitution' => $sub]);
            $d->update(['lines' => $lines]);
            BillingService::recalc($invoice);
        });
    }

    /** Ganti komponen racikan (stok komponen habis). Aturan sama dengan Ganti Obat; jumlah = total komponen. */
    private static function substituteComponent(Dispensing $d, int $index, int $ci, array $in, User $cashier): void
    {
        $lines = $d->lines;
        $line = $lines[$index];
        $cp = $line['components'][$ci] ?? null;
        if (! $cp) self::fail(['component' => 'Pilih komponen racikan yang diganti.']);
        $new = Entity::for('items')->newQuery()->where('is_active', true)->find($in['item_id'] ?? null);
        $reason = trim((string) ($in['reason'] ?? ''));
        $e = [];
        if (! $new) $e['item_id'] = 'Pilih obat pengganti.';
        if ($reason === '') $e['reason'] = 'Isi alasan penggantian obat.';
        if ($e) self::fail($e);
        $need = (float) $cp['total'];
        $same = self::equivalents(['item_id' => $cp['item_id'], 'qty' => $need], $d->outlet_id)->contains('id', $new->id);
        if (! $same) {
            $doctorOk = ! empty($in['doctor_id']) && (int) $in['doctor_id'] === (int) ($d->visit->consultation?->doctor_id ?? $d->visit->doctor_id);
            if (! $doctorOk || ! in_array($in['approval_method'] ?? '', ['telepon', 'langsung'], true) || empty($in['approved_at'])) {
                self::fail(['doctor_id' => 'Penggantian dengan kandungan berbeda wajib persetujuan dokter. Isi nama dokter, cara, dan jam persetujuan.']);
            }
        }
        if (self::available($d->outlet_id, $new->id) + 0.0001 < $need) {
            self::fail(['item_id' => "Stok {$new->name} tidak cukup untuk jumlah ".rtrim(rtrim(number_format($need, 2, '.', ''), '0'), '.').'.']);
        }
        DB::transaction(function () use ($d, $index, $ci, $lines, $line, $cp, $new, $same, $reason, $in, $cashier, $need) {
            $invoice = Invoice::where('visit_id', $d->visit_id)->firstOrFail();
            $sub = ['from_item_id' => $cp['item_id'], 'from_name' => $cp['item_name'], 'reason' => $reason, 'same' => $same, 'by' => $cashier->name, 'at' => now()->toDateTimeString()]
                + ($same ? [] : ['doctor_id' => (int) $in['doctor_id'], 'doctor_name' => User::find($in['doctor_id'])?->name, 'approval_method' => $in['approval_method'], 'approved_at' => $in['approved_at']]);
            $item = isset($cp['invoice_item_id']) ? $invoice->items()->find($cp['invoice_item_id']) : null;
            if ($same) {
                $item?->update(['note' => "Diganti: {$new->name} (harga tetap)"]);
                $price = $cp['price'];
            } else {
                if ($item) BillingService::addItem($invoice, null, 'Koreksi obat racikan (diganti): '.$cp['item_name'], (int) ceil($need), -1 * (float) $cp['price'], 'obat', $item->code);
                $price = (float) $new->price_sell;
                $cp['invoice_item_id'] = self::bill($invoice, "Obat racikan ({$line['item_name']}): {$new->name}", $need, $price, $new->id);
            }
            $line['components'][$ci] = array_merge($cp, ['item_id' => $new->id, 'item_name' => $new->name, 'drug_name' => $new->name, 'price' => $price, 'substituted' => true, 'substitution' => $sub]);
            $lines[$index] = $line;
            $d->update(['lines' => $lines]);
            BillingService::recalc($invoice);
        });
    }

    /** Catat Konsultasi Dokter (F4). Dihentikan → obat keluar dari tagihan dan resep; resep asli tetap. */
    public static function consult(Dispensing $d, int $index, array $in, User $cashier): void
    {
        abort_unless(in_array($cashier->role, ['cashier', 'outlet_admin', 'admin', 'owner'], true), 403);
        abort_unless(in_array($d->status, ['awaiting_validation', 'queued'], true), 409, 'Resep sudah disiapkan farmasi.');
        $lines = $d->lines;
        $line = $lines[$index] ?? abort(404);
        $e = [];
        if (blank($in['problem'] ?? null)) $e['problem'] = 'Isi masalah yang dikonsultasikan.';
        if (empty($in['doctor_id']) || ! User::where('role', 'doctor')->whereKey($in['doctor_id'])->exists()) $e['consult_doctor_id'] = 'Pilih dokter yang dihubungi.';
        if (! in_array($in['decision'] ?? '', ['lanjut', 'diganti', 'dihentikan'], true)) $e['decision'] = 'Pilih keputusan dokter.';
        if (empty($in['at'])) $e['at'] = 'Isi jam konsultasi.';
        if ($e) self::fail($e);
        DB::transaction(function () use ($d, $index, $lines, $line, $in, $cashier) {
            $invoice = Invoice::where('visit_id', $d->visit_id)->firstOrFail();
            if ($in['decision'] === 'dihentikan' && $line['status'] === 'active') {
                foreach ($line['type'] === 'drug' ? [$line] : $line['components'] as $x) {
                    if (! empty($x['invoice_item_id']) && ($it = $invoice->items()->find($x['invoice_item_id']))) {
                        BillingService::addItem($invoice, null, 'Koreksi obat (dihentikan): '.$x['item_name'], (int) $it->qty, -1 * (float) $it->unit_price, 'obat', $it->code);
                    }
                }
                $lines[$index]['status'] = 'stopped';
            }
            $d->update(['lines' => $lines, 'consults' => array_merge($d->consults ?? [], [['line' => $index, 'drug' => $line['item_name'], 'problem' => trim($in['problem']),
                'doctor_id' => (int) $in['doctor_id'], 'doctor_name' => User::find($in['doctor_id'])?->name, 'decision' => $in['decision'], 'at' => $in['at'], 'by' => $cashier->name]])]);
            BillingService::recalc($invoice);
        });
    }

    // ---- K19: antrian, penyiapan, penyerahan ----

    private static function pharmacist(User $u): void
    {
        abort_unless(in_array($u->role, ['pharmacist', 'outlet_admin', 'admin', 'owner'], true), 403, 'Aksi ini untuk petugas farmasi.');
    }

    /** Siapkan (F6). */
    public static function start(Dispensing $d, User $u): void
    {
        self::pharmacist($u);
        if (! self::isPaidOrIgd($d) || $d->status === 'awaiting_validation') self::fail(['prepare' => 'Tagihan belum lunas. Resep belum bisa disiapkan.']);
        abort_unless(in_array($d->status, ['queued', 'preparing'], true), 409, 'Resep ini sudah disiapkan.');
        if ($d->status === 'queued') $d->update(['status' => 'preparing', 'preparing_at' => now(), 'prepared_by' => $u->id]);
    }

    /** Selesai Disiapkan (F8): stok berkurang FEFO per obat/komponen; peracik tercatat. */
    public static function finish(Dispensing $d, User $u): void
    {
        self::pharmacist($u);
        abort_unless($d->status === 'preparing', 409, 'Klik Siapkan dulu.');
        if (! self::isPaidOrIgd($d)) self::fail(['prepare' => 'Tagihan belum lunas. Resep belum bisa disiapkan.']);
        $need = [];
        foreach ($d->lines as $l) {
            if ($l['status'] !== 'active') continue;
            foreach ($l['type'] === 'drug' ? [['item_id' => $l['item_id'], 'item_name' => $l['item_name'], 'total' => $l['qty']]] : $l['components'] as $x) {
                if (! $x['item_id']) self::fail(['stock' => "Obat {$x['item_name']} belum ada di master obat. Lapor ke kasir untuk penggantian."]);
                $need[$x['item_id']] = ['name' => $x['item_name'], 'qty' => ($need[$x['item_id']]['qty'] ?? 0) + (float) $x['total']];
            }
        }
        foreach ($need as $id => $n) {
            $stock = self::available($d->outlet_id, $id);
            if ($stock + 0.0001 < $n['qty']) self::fail(['stock' => "Stok {$n['name']} di depo tinggal ".rtrim(rtrim(number_format($stock, 2, '.', ''), '0'), '.').'. Lapor ke kasir untuk penggantian.']);
        }
        DB::transaction(function () use ($d, $u) {
            $lines = $d->lines;
            foreach ($lines as &$l) {
                if ($l['status'] !== 'active') continue;
                if ($l['type'] === 'drug') {
                    $l['batches'] = StockService::issue($d->outlet_id, $l['item_id'], (float) $l['qty'], 'dispense', 'dispensing', $d->id, $l['item_name']);
                } else {
                    foreach ($l['components'] as &$cp) {
                        $cp['batches'] = StockService::issue($d->outlet_id, $cp['item_id'], (float) $cp['total'], 'dispense', 'dispensing', $d->id, "Racikan {$l['drug_name']}: {$cp['item_name']}");
                    }
                    unset($cp);
                    $l['compounder'] = $u->name; // peracik (F8)
                }
            }
            unset($l);
            $d->update(['lines' => $lines, 'status' => 'ready', 'prepared_at' => now(), 'prepared_by' => $u->id]);
        });
        DepotService::ensureDraft($d->outlet_id); // F10: stok ≤ minimum → draf permintaan
    }

    /** Serahkan (F9). */
    public static function handOver(Dispensing $d, array $in, User $u): void
    {
        self::pharmacist($u);
        abort_unless($d->status === 'ready', 409, 'Obat belum siap diserahkan.');
        $in = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $in);
        $e = [];
        if (strcasecmp(str_replace([' ', '-'], '', (string) ($in['ticket'] ?? '')), str_replace('-', '', $d->visit->queue_code)) !== 0) $e['ticket'] = 'Nomor tiket tidak cocok dengan resep ini.';
        if (empty($in['birth_date']) || optional($d->visit->patient->birth_date)->format('Y-m-d') !== date('Y-m-d', strtotime($in['birth_date']))) $e['birth_date'] = 'Tanggal lahir tidak cocok. Obat tidak bisa diserahkan.';
        $picker = $in['picker'] ?? '';
        if (! in_array($picker, ['pasien', 'keluarga'], true)) $e['picker'] = 'Pilih pengambil: Pasien atau Keluarga.';
        if ($picker === 'keluarga' && (blank($in['picker_name'] ?? null) || blank($in['picker_relation'] ?? null))) $e['picker_name'] = 'Isi nama dan hubungan pengambil dengan pasien.';
        if ($e) self::fail($e);
        $d->update(['status' => 'dispensed', 'dispensed_by' => $u->id, 'dispensed_at' => now(), 'picker' => $picker,
            'picker_name' => $picker === 'keluarga' ? $in['picker_name'] : $d->visit->patient->name, 'picker_relation' => $picker === 'keluarga' ? $in['picker_relation'] : 'Pasien',
            'counseling' => ($in['counseling'] ?? '') ?: null]);
    }

    // ---- Retur obat dari pasien (F14) ----

    public static function requestReturn(Dispensing $d, int $index, array $in, User $cashier): \App\Models\BillingRequest
    {
        abort_unless(in_array($d->status, ['dispensed', 'partially_returned'], true), 409, 'Retur hanya untuk obat yang sudah diserahkan.');
        $line = $d->lines[$index] ?? abort(404);
        abort_unless($line['type'] === 'drug', 422, 'Obat racikan tidak bisa diretur.'); // PT-10 [asumsi]
        $qty = (float) ($in['qty'] ?? 0);
        $e = [];
        if (empty($in['sealed'])) $e['sealed'] = 'Obat hanya bisa diretur bila utuh dan bersegel.';
        if ($qty <= 0 || $qty > (float) $line['qty'] - (float) ($line['returned'] ?? 0)) $e['qty'] = 'Jumlah retur melebihi obat yang diserahkan.';
        if (! in_array($in['refund_method'] ?? '', ['tunai', 'saldo'], true)) $e['refund_method'] = 'Pilih pengembalian Tunai atau Saldo.';
        if (blank($in['reason'] ?? null)) $e['reason'] = 'Isi alasan.';
        if ($e) self::fail($e);
        $invoice = Invoice::where('visit_id', $d->visit_id)->firstOrFail();

        return \App\Models\BillingRequest::create(['outlet_id' => $d->outlet_id, 'invoice_id' => $invoice->id, 'type' => 'drug_return', 'amount' => round($qty * (float) $line['price'], 2),
            'refund_method' => $in['refund_method'], 'reason' => trim($in['reason']), 'status' => 'pending', 'requested_by' => $cashier->id,
            'data' => ['dispensing_id' => $d->id, 'line' => $index, 'qty' => $qty, 'item_id' => $line['item_id'], 'item_name' => $line['item_name']]]);
    }

    /** Disetujui supervisor: stok kembali ke batch asal, status resep, lalu refund diproses CashierService. */
    public static function applyReturn(\App\Models\BillingRequest $req): void
    {
        $data = $req->data;
        $d = Dispensing::findOrFail($data['dispensing_id']);
        $lines = $d->lines;
        $line = $lines[$data['line']];
        $left = (float) $data['qty'];
        foreach (array_reverse($line['batches'] ?? []) as $b) { // kembalikan ke batch asal
            if ($left <= 0.0001) break;
            $q = min($left, (float) $b['qty']);
            StockService::receive($d->outlet_id, $line['item_id'], $q, $b['batch_no'], $b['expiry'], 'patient_return', 'dispensing', $d->id, 'Retur obat pasien');
            $left -= $q;
        }
        if ($left > 0.0001) StockService::receive($d->outlet_id, $line['item_id'], $left, null, null, 'patient_return', 'dispensing', $d->id, 'Retur obat pasien');
        $invoice = $req->invoice()->firstOrFail();
        BillingService::addItem($invoice, null, 'Retur obat: '.$line['item_name'], (int) ceil($data['qty']), -1 * (float) $line['price'], 'obat', null);
        $lines[$data['line']]['returned'] = (float) ($line['returned'] ?? 0) + (float) $data['qty'];
        $d->update(['lines' => $lines, 'status' => 'partially_returned']);
    }
}
