<?php

namespace Tests\Feature;

use App\Core\Billing\BillingService;
use App\Core\Inventory\StockService;
use App\Models\BillingRequest;
use App\Models\CashierShift;
use App\Models\Dispensing;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receivable;
use App\Models\User;
use App\Models\Visit;
use Tests\LocalTestCase;

/** Spec Kasir dan Split Bill: skenario uji KS01–KS20. Tagihan dasar Rp225.500 (bagian 9). */
class CashierSpecTest extends LocalTestCase
{
    private function cashier(): User
    {
        return User::where('role', 'cashier')->firstOrFail();
    }

    private function openShift(float $opening = 500000): void
    {
        $this->actingAs($this->cashier())->post('/billing/shift/open', ['opening_cash' => $opening])->assertSessionHasNoErrors();
    }

    private function visit(string $payer = 'umum', array $patient = []): Visit
    {
        $p = $this->makePatient($patient);

        return Visit::create(['outlet_id' => $this->outlet->id, 'patient_id' => $p->id, 'visit_date' => today(), 'poli' => 'umum', 'queue_no' => Visit::count() + 1, 'status' => 'done', 'payer_type' => $payer]);
    }

    /** Konsultasi 100.000 + rawat luka 50.000 + Amoxicillin 35.500 + Vitamin C 40.000 = 225.500. */
    private function base(?Visit $v = null): Invoice
    {
        $v ??= $this->visit();
        $inv = BillingService::openForVisit($v);
        BillingService::addItem($inv, null, 'Konsultasi dokter umum', 1, 100000, 'layanan', 'KONS-UMUM');
        BillingService::addItem($inv, null, 'Tindakan rawat luka', 1, 50000, 'tindakan', 'TND-LUKA');
        BillingService::addItem($inv, null, 'Obat: Amoxicillin 500mg', 10, 3550, 'obat', 'AMOX');
        BillingService::addItem($inv, null, 'Obat: Vitamin C', 10, 4000, 'obat', 'VITC');

        return $inv->fresh();
    }

    private function accept(Invoice $inv, array $rows)
    {
        return $this->actingAs($this->cashier())->post("/billing/invoices/{$inv->id}/accept", ['rows' => $rows]);
    }

    private function bpjsPatient(Visit $v, array $rules): string
    {
        $ins = Entity::for('insurers')->newQuery()->create(['name' => 'BPJS Kesehatan', 'type' => 'bpjs', 'is_active' => true]);
        foreach ($rules as $r) {
            Entity::for('coverage_rules')->newQuery()->create($r + ['insurer_id' => $ins->id, 'cover_percent' => 100, 'is_active' => true]);
        }
        $v->patient->payers()->create(['type' => 'bpjs', 'provider_name' => 'BPJS Kesehatan', 'policy_no' => '0001', 'is_active' => true, 'priority' => 1]);

        return $ins->id;
    }

    private function shift(): CashierShift
    {
        return CashierShift::openFor($this->cashier()->id);
    }

    public function test_ks01_ks07_cash_full_payment_with_change(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->accept($inv, [['method' => 'tunai', 'amount' => 225500, 'cash_received' => 250000]])->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertEquals(24500, Payment::first()->change_amount);
        $this->assertEquals(500000 + 225500, \App\Core\Billing\CashierService::shiftSummary($this->shift())['expected']);
        $no = Payment::first()->receipt_no;
        $this->get("/billing/invoices/{$inv->id}/receipt?no=$no")->assertOk()->assertSee('Kembalian')->assertSee('Rp24.500')->assertDontSee('SALINAN');
    }

    public function test_ks02_ks03_two_methods_two_payers_one_receipt(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->accept($inv, [['method' => 'tunai', 'amount' => 125500], ['method' => 'edc_debit', 'amount' => 100000, 'reference' => 'APV123', 'payer_type' => 'keluarga', 'payer_name' => 'Rina (kakak)']])->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame(1, Payment::distinct()->count('receipt_no'));
        $this->get("/billing/invoices/{$inv->id}/receipt")->assertSee('Rina (kakak)')->assertSee('EDC Debit')->assertSee('Rp125.500')->assertSee('Rp100.000');
    }

    public function test_ks04_bpjs_partly_not_covered(): void
    {
        $v = $this->visit('bpjs');
        $this->bpjsPatient($v, [['scope' => 'layanan', 'item_code' => '*'], ['scope' => 'tindakan', 'item_code' => '*'], ['scope' => 'obat', 'item_code' => 'AMOX']]);
        $inv = $this->base($v);
        $this->assertEquals(40000, $inv->remaining);
        $this->openShift();
        $this->get("/billing/invoices/{$inv->id}")->assertSee('Tidak ditanggung BPJS Kesehatan')->assertSee('Rp40.000');
        $this->accept($inv, [['method' => 'tunai', 'amount' => 40000]])->assertSessionHasNoErrors();
        $this->assertEquals(185500, Receivable::where('invoice_id', $inv->id)->sum('amount'));
    }

    public function test_ks05_bpjs_insurance_and_patient_with_ceiling(): void
    {
        $v = $this->visit('bpjs');
        $bpjs = $this->bpjsPatient($v, [['scope' => 'layanan', 'item_code' => '*'], ['scope' => 'obat', 'item_code' => '*']]);
        $ins = Entity::for('insurers')->newQuery()->create(['name' => 'Asuransi Sehat', 'type' => 'asuransi', 'is_active' => true]);
        Entity::for('coverage_rules')->newQuery()->create(['insurer_id' => $ins->id, 'scope' => 'tindakan', 'item_code' => '*', 'cover_percent' => 80, 'limit_amount' => 200000, 'is_active' => true]);
        $v->patient->payers()->create(['type' => 'asuransi', 'provider_name' => 'Asuransi Sehat', 'policy_no' => 'AS1', 'is_active' => true, 'priority' => 2]);
        $inv = BillingService::openForVisit($v);
        BillingService::addItem($inv, null, 'Konsultasi', 1, 100000, 'layanan', 'KONS-UMUM');
        BillingService::addItem($inv, null, 'Lab', 1, 300000, 'tindakan', 'LAB-X');
        BillingService::addItem($inv, null, 'Obat', 1, 200000, 'obat', 'OBT');
        $inv = $inv->fresh();
        $this->assertEquals(100000, $inv->remaining);
        $this->openShift();
        $this->accept($inv, [['method' => 'tunai', 'amount' => 100000]])->assertSessionHasNoErrors();
        $this->assertEquals([300000, 200000], Receivable::where('invoice_id', $inv->id)->orderByDesc('amount')->pluck('amount')->map(fn ($a) => (float) $a)->all());
    }

    public function test_ks06_ks11_outpatient_underpayment_rejected(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->accept($inv, [['method' => 'tunai', 'amount' => 200000]])->assertSessionHasErrors(['rows' => 'Pembayaran kurang Rp25.500.']);
        $this->assertSame('open', $inv->fresh()->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_ks08_noncash_overpay_gives_cash_change(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->accept($inv, [['method' => 'edc_debit', 'amount' => 230000, 'reference' => 'APV9']])->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertEquals(4500, \App\Core\Billing\CashierService::shiftSummary($this->shift())['change']);
        $this->get("/billing/invoices/{$inv->id}/receipt")->assertSee('Rp4.500');
    }

    public function test_ks09_credit_card_fee(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->get("/billing/invoices/{$inv->id}")->assertSee('Biaya admin kartu kredit'); // teks bantuan dirender oleh skrip
        $this->accept($inv, [['method' => 'edc_kredit', 'amount' => 225500, 'reference' => 'APV1']])->assertSessionHasNoErrors();
        $this->assertEquals(4510, Payment::first()->card_fee);
        $this->get("/billing/invoices/{$inv->id}/receipt")->assertSee('Biaya admin kartu kredit')->assertSee('Rp4.510');
    }

    public function test_ks10_inpatient_partial_then_paid(): void
    {
        $v = $this->visit();
        $inv = BillingService::openForVisit($v);
        BillingService::addItem($inv, null, 'Rawat inap', 1, 2000000, 'kamar', 'KMR');
        \App\Models\Admission::create(['outlet_id' => $this->outlet->id, 'patient_id' => $v->patient_id, 'visit_id' => $v->id, 'invoice_id' => $inv->id, 'room_id' => (string) \Illuminate\Support\Str::uuid(), 'room_code' => 'R1', 'rate' => 2000000, 'check_in' => today(), 'status' => 'admitted']);
        $this->openShift(2000000);
        $this->accept($inv, [['method' => 'tunai', 'amount' => 1000000]])->assertSessionHasNoErrors();
        $this->assertSame('Sebagian dibayar', $inv->fresh()->status_label);
        $this->get("/billing/invoices/{$inv->id}/receipt")->assertSee('SEBAGIAN');
        $this->accept($inv, [['method' => 'edc_debit', 'amount' => 1000000, 'reference' => 'A1']])->assertSessionHasNoErrors();
        $this->assertSame('Lunas', $inv->fresh()->status_label);
    }

    public function test_ks12_drug_substituted_price_stays(): void
    {
        $v = $this->visit();
        $a = Entity::for('items')->newQuery()->create(['code' => 'AMOXA', 'name' => 'Amoxicillin merk A', 'category' => 'obat', 'price_sell' => 3550, 'is_active' => true]);
        $b = Entity::for('items')->newQuery()->create(['code' => 'AMOXB', 'name' => 'Amoxicillin merk B', 'category' => 'obat', 'price_sell' => 4200, 'is_active' => true]);
        StockService::receive($this->outlet->id, $a->id, 50, 'B1', '2030-01-01', 'distribution_in');
        StockService::receive($this->outlet->id, $b->id, 50, 'B1', '2030-01-01', 'distribution_in');
        Dispensing::create(['outlet_id' => $this->outlet->id, 'visit_id' => $v->id, 'status' => 'dispensed', 'lines' => [['drug_name' => 'Amoxicillin', 'item_id' => $a->id, 'item_name' => 'Amoxicillin merk A', 'qty' => 10, 'price' => 3550]]]);
        StockService::issue($this->outlet->id, $a->id, 10, 'dispense');
        $inv = BillingService::openForVisit($v);
        BillingService::addItem($inv, null, 'Obat: Amoxicillin merk A', 10, 3550, 'obat', 'AMOXA');
        $this->openShift();
        $this->accept($inv->fresh(), [['method' => 'tunai', 'amount' => 35500]]);
        $item = $inv->items()->first();
        $this->actingAs($this->cashier())->post("/billing/items/{$item->id}/substitute", ['item_id' => $b->id])->assertSessionHasNoErrors();
        $this->assertEquals(35500, $inv->fresh()->total);
        $this->assertSame(40.0, StockService::balance($this->outlet->id, $b->id));
        $this->assertSame(50.0, StockService::balance($this->outlet->id, $a->id));
        $this->get("/billing/invoices/{$inv->id}")->assertSee('Diganti: Amoxicillin merk B (harga tetap)');
    }

    public function test_ks13_bpjs_verified_after_payment_overpaid_then_refund(): void
    {
        $v = $this->visit();
        $v->update(['payer_requested' => 'bpjs', 'payer_status' => 'verified']);
        $inv = $this->base($v);
        $this->openShift();
        $this->accept($inv, [['method' => 'tunai', 'amount' => 225500]]);
        $this->bpjsPatient($v, [['scope' => 'layanan', 'item_code' => '*'], ['scope' => 'tindakan', 'item_code' => '*'], ['scope' => 'obat', 'item_code' => 'AMOX']]);
        $this->asRole('registration')->post("/visits/{$v->id}/switch-payer")->assertRedirect();
        $inv = $inv->fresh();
        $this->assertSame('Lunas, ada kelebihan bayar', $inv->status_label);
        $this->assertEquals(185500, $inv->overpaid);
        $this->actingAs($this->cashier())->post("/billing/invoices/{$inv->id}/requests/refund", ['refund_method' => 'tunai', 'reason' => 'BPJS terverifikasi'])->assertSessionHasNoErrors();
        $this->asRole('finance')->post('/billing/approvals/'.BillingRequest::first()->id, ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('Lunas', $inv->fresh()->status_label);
        $this->assertEquals(500000 + 225500 - 185500, \App\Core\Billing\CashierService::shiftSummary($this->shift())['expected']);
    }

    public function test_ks14_ks15_void_approved_and_rejected(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->accept($inv, [['method' => 'tunai', 'amount' => 225500]]);
        $pay = Payment::first();
        $this->actingAs($this->cashier())->post("/billing/invoices/{$inv->id}/requests/void", ['payment_id' => $pay->id, 'reason' => ''])->assertSessionHasErrors(['reason' => 'Isi alasan.']);
        $this->actingAs($this->cashier())->post("/billing/invoices/{$inv->id}/requests/void", ['payment_id' => $pay->id, 'reason' => 'Salah pasien']);
        $req = BillingRequest::firstOrFail();
        $this->asRole('finance')->post("/billing/approvals/{$req->id}", ['decision' => 'reject'])->assertSessionHasErrors(['reject_reason' => 'Isi alasan.']);
        $this->asRole('finance')->post("/billing/approvals/{$req->id}", ['decision' => 'reject', 'reject_reason' => 'Tidak ada bukti']);
        $this->assertSame('accepted', $pay->fresh()->status);
        $this->assertSame('Tidak ada bukti', $req->fresh()->reject_reason);

        $this->actingAs($this->cashier())->post("/billing/invoices/{$inv->id}/requests/void", ['payment_id' => $pay->id, 'reason' => 'Salah pasien']);
        $req2 = BillingRequest::where('status', 'pending')->firstOrFail();
        $this->asRole('finance')->post("/billing/approvals/{$req2->id}", ['decision' => 'approve']);
        $this->assertSame('voided', $pay->fresh()->status);
        $this->assertSame('Belum dibayar', $inv->fresh()->status_label);
        $this->assertEquals(500000, \App\Core\Billing\CashierService::shiftSummary($this->shift())['expected']);
        $this->get("/billing/invoices/{$inv->id}/receipt?no={$pay->receipt_no}")->assertSee('DI-VOID');
    }

    public function test_ks16_void_of_yesterday_is_rejected(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->accept($inv, [['method' => 'tunai', 'amount' => 225500]]);
        $this->travel(1)->days();
        $this->actingAs($this->cashier())->post("/billing/invoices/{$inv->id}/requests/void", ['payment_id' => Payment::first()->id, 'reason' => 'x'])
            ->assertSessionHasErrors(['reason' => 'Pembayaran hari sebelumnya tidak bisa di-void. Gunakan Ajukan Refund.']);
    }

    public function test_ks17_close_shift_with_difference(): void
    {
        $this->openShift(500000);
        // Tunai masuk 975.500 + 250.000 = 1.225.500; kembalian 24.500 → tunai seharusnya 1.701.000.
        foreach ([[975500, 975500], [225500, 250000]] as [$amt, $recv]) {
            $inv = $this->base();
            if ($amt === 975500) {
                BillingService::addItem($inv, null, 'Tambahan', 1, 750000, 'layanan');
            }
            $this->accept($inv->fresh(), [['method' => 'tunai', 'amount' => $amt, 'cash_received' => $recv]])->assertSessionHasNoErrors();
        }
        $this->assertEquals(1701000, \App\Core\Billing\CashierService::shiftSummary($this->shift())['expected']);
        $this->actingAs($this->cashier())->post('/billing/shift/close', ['counted_cash' => ''])->assertSessionHasErrors(['counted_cash' => 'Isi jumlah uang tunai yang dihitung.']);
        $this->actingAs($this->cashier())->post('/billing/shift/close', ['counted_cash' => 1700000])->assertSessionHasErrors(['difference_reason' => 'Ada selisih kurang Rp1.000. Isi alasan selisih.']);
        $this->actingAs($this->cashier())->post('/billing/shift/close', ['counted_cash' => 1700000, 'difference_reason' => 'Uang receh hilang'])->assertSessionHasNoErrors();
        $this->assertSame('closed', CashierShift::first()->status);
    }

    public function test_ks18_no_shift_blocks_payment(): void
    {
        $inv = $this->base();
        $this->actingAs($this->cashier())->get("/billing/invoices/{$inv->id}")->assertSee('Buka shift dulu sebelum menerima pembayaran.')->assertDontSee('Terima Pembayaran');
        $this->accept($inv, [['method' => 'tunai', 'amount' => 225500]])->assertSessionHasErrors(['shift' => 'Buka shift dulu sebelum menerima pembayaran.']);
        $this->assertSame(0, Payment::count());
    }

    public function test_ks19_transfer_needs_confirmation_and_goes_to_outbox(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->accept($inv, [['method' => 'transfer', 'amount' => 225500]])->assertSessionHasErrors([
            'rows.0.reference' => 'Isi nomor referensi Transfer dari struk atau bukti transfer.', 'rows.0.confirmed' => 'Pastikan dana sudah masuk, lalu centang konfirmasi.']);
        $this->accept($inv, [['method' => 'transfer', 'amount' => 225500, 'reference' => 'BCA 998877', 'confirmed' => 1]])->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertTrue(\Illuminate\Support\Facades\DB::table('sync_outbox')->where('entity_id', Payment::first()->id)->exists());
    }

    public function test_ks20_max_three_rows_and_other_validations(): void
    {
        $inv = $this->base();
        $this->openShift();
        $this->get("/billing/invoices/{$inv->id}")->assertSee('Maksimal 3 pembayaran untuk satu tagihan.')->assertSee('+ Tambah Baris');
        $row = ['method' => 'tunai', 'amount' => 50000];
        $this->accept($inv, [$row, $row, $row, $row])->assertSessionHasErrors(['rows' => 'Maksimal 3 pembayaran untuk satu tagihan.']);
        $this->accept($inv, [])->assertSessionHasErrors(['rows' => 'Tambahkan minimal satu pembayaran.']);
        $this->accept($inv, [['method' => 'tunai', 'amount' => 0, 'cash_received' => 5]])->assertSessionHasErrors(['rows.0.amount' => 'Isi nominal lebih dari Rp0.']);
        $this->accept($inv, [['method' => 'tunai', 'amount' => 225500, 'cash_received' => 200000]])->assertSessionHasErrors(['rows.0.cash_received' => 'Uang diterima kurang dari nominal tunai.']);
        $this->accept($inv, [['method' => 'tunai', 'amount' => 225500, 'payer_type' => 'lainnya']])->assertSessionHasErrors(['rows.0.payer_name' => 'Isi nama pembayar.']);
    }
}
