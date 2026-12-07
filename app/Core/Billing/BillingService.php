<?php

namespace App\Core\Billing;

use App\Core\Outlet\CurrentOutlet;
use App\Models\Consultation;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/** Semua perubahan tagihan lewat sini. Tidak ada penghapusan: koreksi = pembayaran pembalik atau void + alasan. */
class BillingService
{
    public static function createForVisit(Visit $visit, Consultation $c): Invoice
    {
        return DB::transaction(function () use ($visit, $c) {
            if ($existing = Invoice::where('visit_id', $visit->id)->first()) {
                return $existing;
            }

            $invoice = self::openForVisit($visit);

            // Konsultasi otomatis hanya bila dokter belum mencatatnya sebagai tindakan (Spec Halaman Dokter: tindakan wajib).
            $procTariffs = Tariff::whereIn('id', array_column($c->procedures ?? [], 'tariff_id'))->pluck('category');
            $kons = $procTariffs->contains('konsultasi') ? null : Tariff::where('code', 'KONS-'.strtoupper($visit->poli))->first();
            if ($procTariffs->doesntContain('konsultasi')) self::addItem($invoice, $kons?->id, $kons?->name ?? 'Konsultasi '.$visit->poli, 1, (float) ($kons->price ?? 0), 'layanan', $kons?->code);

            foreach ($c->procedures ?? [] as $p) {
                $t = Tariff::find($p['tariff_id'] ?? null);
                if ($t) {
                    self::addItem($invoice, $t->id, $t->name, max(1, (int) ($p['qty'] ?? 1)), (float) $t->price, $t->category === 'konsultasi' ? 'layanan' : 'tindakan', $t->code);
                }
            }

            self::recalc($invoice);

            return $invoice->fresh();
        });
    }

    /** Membuat tagihan kosong untuk sebuah kunjungan (idempotent). */
    public static function openForVisit(Visit $visit): Invoice
    {
        return Invoice::where('visit_id', $visit->id)->first() ?? Invoice::create([
            'outlet_id' => $visit->outlet_id,
            'visit_id' => $visit->id,
            'number' => 'INV-'.now()->format('ymd').'-'.str_pad((string) CurrentOutlet::next('inv:'.$visit->outlet_id.':'.now()->format('ymd')), 4, '0', STR_PAD_LEFT),
            'status' => 'open',
        ]);
    }

    public static function addItem(Invoice $invoice, ?string $tariffId, string $description, int $qty, float $unitPrice, string $scope = 'layanan', ?string $code = null, array $extra = []): void
    {
        // Tagihan bertambah setelah lunas membentuk sisa baru (Spec Kasir 16); hanya Void yang menolak item.
        abort_if($invoice->status === 'void', 409, 'Tagihan sudah void.');
        abort_if($invoice->fresh()?->locked_at, 409, 'Folio sudah dikunci saat settlement.');
        $invoice->items()->create($extra + [
            'tariff_id' => $tariffId,
            'description' => $description,
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'amount' => round($qty * $unitPrice, 2),
            'scope' => $scope,
            'code' => $code,
        ]);
        self::recalc($invoice);
    }

    public static function recalc(Invoice $invoice): void
    {
        $invoice->refresh();
        if ($invoice->status === 'void') {
            return;
        }
        $total = round((float) $invoice->items()->sum('amount'), 2);
        $paid = round((float) $invoice->payments()->whereNotIn('kind', \App\Models\Payment::DEPOSIT_KINDS)->sum('amount'), 2);
        $invoice->total = $total;
        $cov = CoverageService::compute($invoice);
        // Lunas bila bagian pasien (total − penjamin − diskon) sudah terbayar; bagian pasien Rp0 = Lunas otomatis.
        $due = max(0, round($total - (float) $cov['covered'] - (float) $invoice->discount_total, 2));
        $status = $paid + 0.001 >= $due ? 'paid' : 'open';
        $invoice->update(['total' => $total, 'status' => $status, 'coverage' => $cov['payers'], 'coverage_total' => $cov['covered']]);
        if ($status === 'paid' && $total > 0 && config('erp.mode') === 'local') {
            DoctorFeeService::generate($invoice);
        }
        // Order lab/radiologi yang menunggu bayar dilepas ke antrian begitu bagian pasien lunas (Spec Lab & Radiologi L2/R2).
        \App\Core\Lab\SupportOrders::releaseIfPaid($invoice->fresh());
        \App\Core\Emergency\ErService::closeIfSettled($invoice->fresh());
        \App\Core\Inpatient\InpatientService::markSettled($invoice->fresh());
        \App\Core\Emr\ReferralService::sync($invoice->fresh()); // Spec Rujukan RJ2
        \App\Core\Pharmacy\PharmacyService::sync($invoice->fresh()); // Spec Farmasi F5
    }

    public static function addPayment(Invoice $invoice, string $method, float $amount, ?string $note, int $cashierId): Payment
    {
        return DB::transaction(function () use ($invoice, $method, $amount, $note, $cashierId) {
            $invoice->refresh();
            abort_unless($invoice->status === 'open', 409, 'Tagihan tidak terbuka untuk pembayaran.');
            abort_unless($amount > 0, 422, 'Nominal harus lebih dari 0.');
            abort_if($amount > $invoice->remaining + 0.001, 422, 'Nominal melebihi sisa tagihan.');

            $p = Payment::create([
                'invoice_id' => $invoice->id, 'method' => $method, 'payer_note' => $note,
                'amount' => $amount, 'kind' => 'payment', 'cashier_id' => $cashierId, 'paid_at' => now(),
            ]);
            self::recalc($invoice);

            return $p;
        });
    }

    public static function reversePayment(Payment $payment, string $reason, int $userId): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $userId) {
            abort_unless($payment->kind === 'payment', 422, 'Hanya pembayaran yang bisa dibalik.');
            abort_if(Payment::where('reverses_id', $payment->id)->exists(), 409, 'Pembayaran ini sudah dibalik.');
            $invoice = $payment->invoice()->firstOrFail();
            abort_if($invoice->status === 'void', 409, 'Tagihan sudah void.');

            $rev = Payment::create([
                'invoice_id' => $invoice->id, 'method' => $payment->method, 'payer_note' => $payment->payer_note,
                'amount' => -1 * (float) $payment->amount, 'kind' => 'reversal', 'reverses_id' => $payment->id,
                'reason' => $reason, 'cashier_id' => $userId, 'paid_at' => now(),
            ]);
            self::recalc($invoice);

            return $rev;
        });
    }

    public static function void(Invoice $invoice, string $reason, int $userId): void
    {
        abort_if($invoice->status === 'void', 409, 'Tagihan sudah void.');
        abort_if($invoice->payments()->exists(), 422, 'Tagihan yang pernah dibayar tidak dapat di-void.');
        $at = now();
        $history = $invoice->status_history ?? [];
        $history[] = ['status' => 'void', 'reason' => $reason, 'actor_id' => $userId, 'actor_name' => User::find($userId)?->name, 'created_at' => $at->toIso8601String()];
        $invoice->update(['status' => 'void', 'voided_at' => $at, 'void_reason' => $reason, 'voided_by' => $userId, 'status_history' => $history]);
        DoctorFeeService::cancelForInvoice($invoice);
    }

    public static function reopen(Invoice $invoice, string $reason, int $userId): void
    {
        DB::transaction(function () use ($invoice, $reason, $userId) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'void', 409, 'Hanya tagihan Void yang bisa dibuka kembali.');
            abort_if(abs((float) $locked->paid) > 0.001, 409, 'Tagihan dengan pembayaran tidak bisa dibuka kembali.');
            $at = now();
            $history = $locked->status_history ?? [];
            if (! collect($history)->contains(fn ($event) => ($event['status'] ?? null) === 'void')) {
                $history[] = ['status' => 'void', 'reason' => $locked->void_reason, 'actor_id' => $locked->voided_by, 'actor_name' => User::find($locked->voided_by)?->name, 'created_at' => $locked->voided_at?->toIso8601String()];
            }
            $history[] = ['status' => 'open', 'reason' => $reason, 'actor_id' => $userId, 'actor_name' => User::find($userId)?->name, 'created_at' => $at->toIso8601String()];
            $locked->update(['status' => 'open', 'status_history' => $history]);
        });
    }
}
