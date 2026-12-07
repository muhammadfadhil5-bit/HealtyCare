<?php

namespace App\Core\Billing;

use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\BillingRequest;
use App\Models\CashierShift;
use App\Models\Dispensing;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Kasir dan split bill (Spec Kasir dan Split Bill). Semua validasi dicek di server. */
class CashierService
{
    public const MAX_ROWS = 3;
    public const NONCASH = ['edc_debit', 'edc_kredit', 'transfer', 'qris'];

    public static function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    // ---- Shift (K1, K14) ----

    public static function openShift(User $cashier, float $opening): CashierShift
    {
        if (CashierShift::openFor($cashier->id)) {
            throw ValidationException::withMessages(['opening_cash' => 'Shift Anda masih terbuka. Tutup dulu sebelum membuka shift baru.']);
        }

        return CashierShift::create(['outlet_id' => CurrentOutlet::id(), 'cashier_id' => $cashier->id, 'opening_cash' => $opening, 'opened_at' => now(), 'status' => 'open']);
    }

    public static function requireShift(User $cashier): CashierShift
    {
        return CashierShift::openFor($cashier->id) ?? throw ValidationException::withMessages(['shift' => 'Buka shift dulu sebelum menerima pembayaran.']);
    }

    /** Rekap tunai dan non-tunai satu shift (6.4). */
    public static function shiftSummary(CashierShift $shift): array
    {
        $pays = Payment::where('shift_id', $shift->id)->get();
        $accepted = $pays->whereIn('kind', ['payment', 'deposit']);
        $cashIn = (float) $accepted->where('method', 'tunai')->sum(fn ($p) => (float) ($p->cash_received ?? $p->amount));
        $change = (float) $accepted->sum('change_amount');
        // Pembalik (void/refund) tunai yang dibayarkan dari laci shift ini.
        $cashOut = (float) $pays->whereIn('kind', ['reversal', 'refund', 'deposit_refund'])->where('method', 'tunai')->sum(fn ($p) => -(float) $p->amount);
        $nonCash = collect(self::NONCASH)->mapWithKeys(fn ($m) => [$m => ['count' => $accepted->where('method', $m)->count(),
            'amount' => (float) $accepted->where('method', $m)->sum(fn ($p) => (float) ($p->cash_received ?? $p->amount) + (float) $p->card_fee)]]);
        $voids = $pays->where('kind', 'reversal');
        $refunds = $pays->where('kind', 'refund');

        return [
            'opening' => (float) $shift->opening_cash, 'cash_in' => round($cashIn, 2), 'change' => round($change, 2), 'cash_out' => round($cashOut, 2),
            'expected' => round((float) $shift->opening_cash + $cashIn - $change - $cashOut, 2),
            'non_cash' => $nonCash->all(),
            'voids' => ['count' => $voids->count(), 'amount' => round(-(float) $voids->sum('amount'), 2)],
            'refunds' => ['count' => $refunds->count(), 'amount' => round(-(float) $refunds->sum('amount'), 2)],
        ];
    }

    public static function closeShift(CashierShift $shift, $counted, ?string $reason): CashierShift
    {
        abort_unless($shift->status === 'open', 409, 'Shift sudah ditutup.');
        if ($counted === null || $counted === '') {
            throw ValidationException::withMessages(['counted_cash' => 'Isi jumlah uang tunai yang dihitung.']);
        }
        $sum = self::shiftSummary($shift);
        $diff = round((float) $counted - $sum['expected'], 2);
        if (abs($diff) > 0.001 && trim((string) $reason) === '') {
            throw ValidationException::withMessages(['difference_reason' => 'Ada selisih '.($diff < 0 ? 'kurang' : 'lebih').' '.self::rp(abs($diff)).'. Isi alasan selisih.']);
        }
        $shift->update(['status' => 'closed', 'closed_at' => now(), 'expected_cash' => $sum['expected'], 'counted_cash' => (float) $counted,
            'difference' => $diff, 'difference_reason' => trim((string) $reason) ?: null, 'summary' => $sum]);

        return $shift;
    }

    // ---- Terima Pembayaran (K4) ----

    /**
     * $rows: [{payer_type, payer_name, method, amount, reference, cash_received, confirmed}]
     * Mengembalikan nomor kwitansi.
     */
    public static function accept(Invoice $invoice, array $rows, User $cashier): string
    {
        $shift = self::requireShift($cashier);
        $invoice->refresh();
        abort_if($invoice->status === 'void', 409, 'Tagihan sudah void.');
        $rows = array_values(array_filter($rows, fn ($r) => collect($r)->except(['payer_type'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty()));
        if (! $rows) {
            throw ValidationException::withMessages(['rows' => 'Tambahkan minimal satu pembayaran.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['rows' => 'Maksimal 3 pembayaran untuk satu tagihan.']);
        }
        $errors = [];
        $methods = config('erp.cashier_methods');
        foreach ($rows as $i => &$r) {
            $r['amount'] = self::num($r['amount'] ?? null);
            $r['method'] = (string) ($r['method'] ?? '');
            $r['payer_type'] = in_array($r['payer_type'] ?? 'pasien', ['pasien', 'keluarga', 'lainnya'], true) ? ($r['payer_type'] ?? 'pasien') : 'pasien';
            if (! isset($methods[$r['method']])) {
                $errors["rows.$i.method"] = 'Pilih metode pembayaran.';
                continue;
            }
            if ($r['amount'] <= 0) {
                $errors["rows.$i.amount"] = 'Isi nominal lebih dari Rp0.';
            }
            if ($r['payer_type'] !== 'pasien' && trim((string) ($r['payer_name'] ?? '')) === '') {
                $errors["rows.$i.payer_name"] = 'Isi nama pembayar.';
            }
            if ($r['method'] === 'tunai') {
                $r['cash_received'] = self::num($r['cash_received'] ?? null) ?: $r['amount'];
                if ($r['cash_received'] + 0.001 < $r['amount']) {
                    $errors["rows.$i.cash_received"] = 'Uang diterima kurang dari nominal tunai.';
                }
            } else {
                if (trim((string) ($r['reference'] ?? '')) === '') {
                    $errors["rows.$i.reference"] = 'Isi nomor referensi '.$methods[$r['method']].' dari struk atau bukti transfer.';
                }
                if (in_array($r['method'], ['transfer', 'qris'], true) && empty($r['confirmed'])) {
                    $errors["rows.$i.confirmed"] = 'Pastikan dana sudah masuk, lalu centang konfirmasi.';
                }
            }
        }
        unset($r);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($invoice, $rows, $cashier, $shift) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $remaining = $invoice->remaining;
            $total = round(array_sum(array_column($rows, 'amount')), 2);
            if ($total + 0.001 < $remaining && ! $invoice->allows_partial) {
                throw ValidationException::withMessages(['rows' => 'Pembayaran kurang '.self::rp($remaining - $total).'.']);
            }
            // Kelebihan dikembalikan tunai dari laci (C7): kembalian dibebankan ke baris tunai dulu, lalu non-tunai.
            $change = max(0, round($total - $remaining, 2));
            $cashChange = 0.0;
            foreach ($rows as $r) {
                if ($r['method'] === 'tunai') {
                    $cashChange += $r['cash_received'] - $r['amount'];
                }
            }
            $drawer = self::shiftSummary($shift)['expected'] + array_sum(array_map(fn ($r) => $r['method'] === 'tunai' ? $r['cash_received'] : 0, $rows));
            $totalChange = round($change + $cashChange, 2);
            if ($totalChange > $drawer + 0.001) {
                throw ValidationException::withMessages(['rows' => 'Uang tunai di laci tidak cukup untuk kembalian '.self::rp($totalChange).'.']);
            }
            $receipt = 'KW-'.now()->format('ymd').'-'.str_pad((string) CurrentOutlet::next('kw:'.$invoice->outlet_id.':'.now()->format('ymd')), 4, '0', STR_PAD_LEFT);
            $left = $change;
            $order = collect($rows)->sortBy(fn ($r) => $r['method'] === 'tunai' ? 0 : 1)->all();
            foreach ($order as $r) {
                $take = min($left, $r['amount']);
                $left = round($left - $take, 2);
                $applied = round($r['amount'] - $take, 2);
                $rowChange = $take + ($r['method'] === 'tunai' ? $r['cash_received'] - $r['amount'] : 0);
                $fee = $r['method'] === 'edc_kredit' ? round($r['amount'] * (float) config('erp.credit_card_fee_percent', 0) / 100, 2) : 0;
                Payment::create([
                    'invoice_id' => $invoice->id, 'method' => $r['method'], 'amount' => $applied, 'kind' => 'payment', 'cashier_id' => $cashier->id, 'paid_at' => now(),
                    'shift_id' => $shift->id, 'receipt_no' => $receipt, 'payer_type' => $r['payer_type'], 'payer_name' => $r['payer_type'] === 'pasien' ? null : trim($r['payer_name']),
                    'payer_note' => $r['payer_type'] === 'pasien' ? 'Pasien' : trim($r['payer_name']), 'reference' => trim((string) ($r['reference'] ?? '')) ?: null,
                    'cash_received' => $r['method'] === 'tunai' ? $r['cash_received'] : $r['amount'], 'change_amount' => round($rowChange, 2), 'card_fee' => $fee, 'status' => 'accepted',
                ]);
            }
            BillingService::recalc($invoice);
            self::syncReceivables($invoice->fresh());

            return $receipt;
        });
    }

    /** Bagian penjamin jadi piutang (C14) saat tagihan Lunas. */
    public static function syncReceivables(Invoice $invoice): void
    {
        if ($invoice->status !== 'paid') {
            return;
        }
        foreach ($invoice->coverage ?? [] as $c) {
            $r = Receivable::firstOrNew(['invoice_id' => $invoice->id, 'payer_label' => $c['label']]);
            $r->fill(['outlet_id' => $invoice->outlet_id, 'insurer_id' => $c['insurer_id'] ?? null, 'amount' => $c['amount'], 'status' => 'open'])->save();
        }
    }

    // ---- Pengajuan dan persetujuan (K5, K6, K8–K12) ----

    public static function request(Invoice $invoice, string $type, array $d, User $by): BillingRequest
    {
        $reason = trim((string) ($d['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan.']);
        }
        $payment = null;
        $amount = 0.0;
        $percent = null;
        if ($type === 'deferred') {
            // Spec IGD G11: Tagihan Tertunda untuk IGD dengan disposisi Rujuk atau Meninggal; perlu supervisor.
            abort_unless($invoice->status === 'open' && ! $invoice->deferred_at, 409, 'Tagihan ini tidak bisa ditunda.');
            abort_unless(\App\Models\ErCase::where('visit_id', $invoice->visit_id)->whereIn('disposition', ['dirujuk', 'meninggal'])->exists()
                || \App\Models\Admission::where('invoice_id', $invoice->id)->whereIn('discharge_type', ['aps', 'meninggal'])->whereNotNull('settled_at')->exists(),
                409, 'Tagihan Tertunda hanya untuk pasien IGD yang dirujuk/meninggal atau rawat inap pulang paksa/meninggal setelah settlement.');
            $errors = [];
            if (trim((string) ($d['responsible_name'] ?? '')) === '') $errors['responsible_name'] = 'Isi nama penanggung jawab.';
            if (! preg_match('/^\+?\d[\d\s-]{6,}$/', trim((string) ($d['responsible_phone'] ?? '')))) $errors['responsible_phone'] = 'Isi nomor HP penanggung jawab.';
            if ($errors) throw ValidationException::withMessages($errors);
            $amount = $invoice->remaining;
        } elseif ($type === 'void') {
            $payment = Payment::where('invoice_id', $invoice->id)->findOrFail($d['payment_id'] ?? null);
            abort_unless($payment->kind === 'payment' && $payment->status === 'accepted', 409, 'Pembayaran ini tidak bisa di-void.');
            if (! $payment->paid_at->isToday()) {
                throw ValidationException::withMessages(['reason' => 'Pembayaran hari sebelumnya tidak bisa di-void. Gunakan Ajukan Refund.']);
            }
            $amount = (float) $payment->amount;
            if (! in_array($d['refund_method'] ?? 'tunai', ['tunai', 'saldo'], true)) {
                $d['refund_method'] = 'tunai';
            }
        } elseif ($type === 'refund') {
            abort_unless($invoice->status === 'paid', 409, 'Refund hanya untuk tagihan Lunas.');
            $amount = self::num($d['amount'] ?? null) ?: $invoice->overpaid;
            if ($amount <= 0 || $amount > $invoice->paid + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Isi nominal refund lebih dari Rp0 dan tidak melebihi yang sudah dibayar.']);
            }
            if (! in_array($d['refund_method'] ?? '', ['tunai', 'saldo'], true)) {
                throw ValidationException::withMessages(['refund_method' => 'Pilih pengembalian Tunai atau Saldo.']);
            }
        } else {
            abort_unless($invoice->status === 'open', 409, 'Diskon hanya untuk tagihan yang belum lunas.');
            $percent = self::num($d['percent'] ?? null) ?: null;
            $amount = $percent ? round(($invoice->total - (float) $invoice->coverage_total) * $percent / 100, 2) : self::num($d['amount'] ?? null);
            if ($amount <= 0 || $amount > $invoice->remaining + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Isi diskon lebih dari Rp0 dan tidak melebihi sisa tagihan.']);
            }
        }
        if ($payment) {
            $payment->update(['status' => 'pending_void']);
        }

        return BillingRequest::create(['outlet_id' => $invoice->outlet_id, 'invoice_id' => $invoice->id, 'payment_id' => $payment?->id, 'type' => $type, 'amount' => $amount,
            'percent' => $percent, 'refund_method' => $d['refund_method'] ?? null, 'reason' => $reason, 'status' => 'pending', 'requested_by' => $by->id]
            + ($type === 'deferred' ? ['responsible_name' => trim($d['responsible_name']), 'responsible_phone' => trim($d['responsible_phone'])] : []));
    }

    public static function decide(BillingRequest $req, bool $approve, User $by, ?string $rejectReason = null): void
    {
        abort_unless($req->status === 'pending', 409, 'Pengajuan sudah diputuskan.');
        if ((int) $req->requested_by === (int) $by->id) {
            throw ValidationException::withMessages(['decision' => 'Pengajuan sendiri tidak bisa disetujui atau ditolak sendiri.']);
        }
        if (! $approve && trim((string) $rejectReason) === '') {
            throw ValidationException::withMessages(['reject_reason' => 'Isi alasan.']);
        }
        DB::transaction(function () use ($req, $approve, $by, $rejectReason) {
            $req->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'reject_reason' => $approve ? null : trim($rejectReason)]);
            $invoice = $req->invoice()->firstOrFail();
            if (! $approve) {
                if ($req->type === 'void') {
                    $req->payment->update(['status' => 'accepted']);
                }

                return;
            }
            if ($req->type === 'deferred') {
                // Sisa tagihan menjadi piutang pasien (C14); kunjungan IGD Selesai.
                $invoice->update(['deferred_at' => now()]);
                Receivable::create(['outlet_id' => $invoice->outlet_id, 'invoice_id' => $invoice->id, 'payer_label' => 'Pasien (Tagihan Tertunda): '.$req->responsible_name.' · '.$req->responsible_phone,
                    'insurer_id' => null, 'amount' => $invoice->remaining, 'status' => 'open']);
                \App\Core\Emergency\ErService::closeIfSettled($invoice->fresh());
                \App\Core\Inpatient\InpatientService::markSettled($invoice->fresh());

                return;
            }
            if ($req->type === 'discount') {
                $invoice->update(['discount_total' => round((float) $invoice->discount_total + (float) $req->amount, 2)]);
                BillingService::recalc($invoice);

                return;
            }
            if ($req->type === 'drug_return') { // Spec Farmasi F14: stok kembali ke batch asal, lalu refund
                \App\Core\Pharmacy\PharmacyService::applyReturn($req);
            }
            // Void / refund: transaksi pembalik (C46). Tunai keluar dari laci shift asal (void) atau shift berjalan penyetuju-kasir (refund).
            $p = $req->payment;
            $shiftId = $req->type === 'void' ? $p->shift_id : (CashierShift::openFor($req->requested_by)?->id);
            $method = $req->refund_method === 'saldo' ? 'saldo' : 'tunai';
            Payment::create(['invoice_id' => $invoice->id, 'method' => $method, 'amount' => -1 * (float) $req->amount, 'kind' => $req->type === 'void' ? 'reversal' : 'refund',
                'reverses_id' => $p?->id, 'reason' => $req->reason, 'cashier_id' => $by->id, 'paid_at' => now(), 'shift_id' => $shiftId, 'status' => 'accepted',
                'payer_note' => $p?->payer_note]);
            if ($method === 'saldo' && $invoice->visit) {
                Patient::whereKey($invoice->visit->patient_id)->increment('balance', (float) $req->amount);
            }
            if ($p) {
                $p->update(['status' => 'voided']);
            }
            BillingService::recalc($invoice);
            // Spec HR K8: pembayaran di-void sehingga tagihan tidak lunas lagi → fee ikut batal/dikoreksi.
            if ($req->type === 'void' && $invoice->fresh()->status !== 'paid') {
                DoctorFeeService::cancelForInvoice($invoice);
            }
        });
    }

    // ---- Ganti Obat kandungan sama (K13) ----

    public static function substitute(InvoiceItem $item, string $newItemId, User $by): void
    {
        $invoice = $item->invoice;
        abort_if($invoice->status === 'void', 409, 'Tagihan sudah void.');
        abort_unless($item->scope === 'obat', 422, 'Hanya item obat yang bisa diganti.');
        $new = Entity::for('items')->newQuery()->findOrFail($newItemId);
        DB::transaction(function () use ($item, $new, $invoice) {
            $old = trim(preg_replace('/^Obat:\s*/', '', $item->description));
            $d = Dispensing::where('visit_id', $invoice->visit_id)->first();
            $lines = $d?->lines ?? [];
            foreach ($lines as &$l) {
                if (($l['item_name'] ?? null) && str_contains($old, $l['item_name'])) {
                    if ($d->status === 'dispensed') {
                        // Obat lama dikembalikan ke stok, obat pengganti dikeluarkan.
                        StockService::receive($invoice->outlet_id, $l['item_id'], (float) $l['qty'], null, null, 'return', 'dispensing', $d->id, 'Ganti obat kasir');
                        StockService::issue($invoice->outlet_id, $new->id, (float) $l['qty'], 'dispense', 'dispensing', $d->id, $new->name);
                    }
                    $l['item_id'] = $new->id;
                    $l['item_name'] = $new->name;
                    $l['substituted'] = true;
                    $l['reason'] = $l['reason'] ?? 'Diganti kasir (kandungan sama)';
                }
            }
            unset($l);
            $d?->update(['lines' => $lines]);
            // Harga untuk pasien tetap (keputusan spec): hanya keterangan yang berubah.
            $item->update(['note' => "Diganti: {$new->name} (harga tetap)"]);
        });
    }

    private static function num($v): float
    {
        if ($v === null || $v === '') {
            return 0.0;
        }
        $s = str_replace(['Rp', ' '], '', (string) $v);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace('.', '', $s); // format Indonesia: 225.500
        }

        return round((float) str_replace(',', '.', $s), 2);
    }
}
