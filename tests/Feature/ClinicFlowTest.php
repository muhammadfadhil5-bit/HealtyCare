<?php

namespace Tests\Feature;

use App\Core\Billing\BillingService;
use App\Models\Consultation;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Tariff;
use App\Models\Visit;
use Tests\LocalTestCase;

class ClinicFlowTest extends LocalTestCase
{
    public function test_register_patient_generates_mrn_and_queue_numbers(): void
    {
        $this->asRole('registration')->post('/patients', ['name' => 'Siti', 'birth_date' => '1995-01-01', 'sex' => 'P'])->assertRedirect();
        $p = Patient::firstWhere('name', 'Siti');
        $this->assertSame('KP-01-000001', $p->mrn);

        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum'])->assertRedirect('/visits/'.Visit::first()->id);
        $this->assertSame(1, Visit::first()->queue_no);
        $this->assertSame('triage_waiting', Visit::first()->status);

        $p2 = $this->makePatient(['name' => 'Andi']);
        $this->asRole('registration')->post("/patients/{$p2->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $this->assertSame(2, Visit::where('patient_id', $p2->id)->first()->queue_no);
    }

    public function test_duplicate_active_visit_same_poli_is_blocked(): void
    {
        $p = $this->makePatient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum'])->assertSessionHasErrors('poli');
        $this->assertSame(1, Visit::count());
    }

    public function test_poli_not_offered_by_outlet_is_rejected(): void
    {
        $p = $this->makePatient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'gigi', 'payer_type' => 'umum'])->assertSessionHasErrors('poli');
    }

    public function test_doctor_finalizes_visit_and_invoice_is_created_and_published(): void
    {
        $p = $this->makePatient(['ihs_number' => 'P100']);
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $visit = $this->completeTriage(Visit::firstOrFail());
        $tindakan = Tariff::where('code', 'TND-NEBUL')->first();

        $this->asRole('doctor')->get("/emr/visits/{$visit->id}")->assertOk();
        $this->assertSame('in_exam', $visit->fresh()->status);

        $body = ['subjective' => 'Batuk', 'assessment' => 'ISPA', 'plan' => 'Obat simtomatik', 'diagnoses' => [['icd10' => 'J06.9', 'name' => 'ISPA']], 'procedures' => [['tariff_id' => $tindakan->id, 'qty' => 1]], 'prescriptions' => [['drug_name' => 'Paracetamol', 'qty' => 10, 'instruction' => '3 x 1']]];
        $this->asRole('doctor')->put("/emr/visits/{$visit->id}/finalize", $body)->assertRedirect('/emr');

        $this->assertSame('done', $visit->fresh()->status);
        $inv = Invoice::firstOrFail();
        $this->assertEquals(110000, $inv->total);   // konsultasi 50.000 + nebulizer 60.000
        $this->assertDatabaseHas('sync_outbox', ['entity' => 'encounters', 'entity_id' => $visit->id]);

        // rekam medis final terkunci
        $this->asRole('doctor')->put("/emr/visits/{$visit->id}", ['subjective' => 'ubah'])->assertStatus(409);
    }

    public function test_finalize_requires_diagnosis(): void
    {
        $p = $this->makePatient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $visit = $this->completeTriage(Visit::firstOrFail());
        $this->asRole('doctor')->get("/emr/visits/{$visit->id}");
        $this->asRole('doctor')->put("/emr/visits/{$visit->id}/finalize", ['subjective' => 'x'])->assertSessionHasErrors('diagnoses');
        $this->assertSame('in_exam', $visit->fresh()->status);
        $this->assertSame(0, Invoice::count());
    }

    public function test_cashier_queue_has_invoice_preview(): void
    {
        $inv = $this->invoice(100000);
        $this->asRole('cashier')->get('/billing')->assertOk()->assertSee('invoice-preview-'.$inv->id)->assertSee($inv->items()->first()->description)->assertSee('Bayar')->assertDontSee('@else', false);
    }

    private function invoice(float $total = 100000): Invoice
    {
        $p = $this->makePatient();
        $v = Visit::create(['outlet_id' => $this->outlet->id, 'patient_id' => $p->id, 'visit_date' => today(), 'poli' => 'umum', 'queue_no' => Visit::count() + 1, 'status' => 'done']);
        $c = Consultation::create(['visit_id' => $v->id, 'doctor_id' => 1, 'status' => 'final']);
        Tariff::where('code', 'KONS-UMUM')->update(['price' => $total]);

        return BillingService::createForVisit($v, $c);
    }

    public function test_split_bill_until_paid(): void
    {
        $inv = $this->invoice(100000);
        $this->payInvoice($inv, [['method' => 'tunai', 'amount' => 40000], ['method' => 'qris', 'amount' => 60000, 'reference' => 'QR123', 'confirmed' => 1]])->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame(2, $inv->payments()->count());
    }

    public function test_outpatient_underpay_is_rejected(): void
    {
        $inv = $this->invoice(100000);
        $this->payInvoice($inv, [['method' => 'tunai', 'amount' => 40000]])->assertSessionHasErrors(['rows' => 'Pembayaran kurang Rp60.000.']);
        $this->assertSame(0, $inv->payments()->count());
    }

    public function test_payment_void_keeps_original_and_reopens_invoice(): void
    {
        $inv = $this->invoice(100000);
        $this->payInvoice($inv, [['method' => 'tunai', 'amount' => 100000]]);
        $pay = $inv->payments()->first();
        $this->asRole('cashier')->post("/billing/invoices/{$inv->id}/requests/void", ['payment_id' => $pay->id, 'reason' => 'salah input'])->assertSessionHasNoErrors();
        $req = \App\Models\BillingRequest::firstOrFail();
        $this->asRole('cashier')->post("/billing/approvals/{$req->id}", ['decision' => 'approve'])->assertForbidden();   // kasir tidak boleh menyetujui
        $this->asRole('finance')->post("/billing/approvals/{$req->id}", ['decision' => 'approve'])->assertRedirect();

        $this->assertSame(2, $inv->payments()->count());           // asli tetap ada + pembalik
        $this->assertSame('voided', $pay->fresh()->status);
        $this->assertSame('open', $inv->fresh()->status);
    }

    public function test_void_invoice_needs_no_payment_and_reason(): void
    {
        $inv = $this->invoice(100000);
        $this->payInvoice($inv, [['method' => 'tunai', 'amount' => 100000]]);
        $this->asRole('cashier')->post("/billing/invoices/{$inv->id}/void", ['reason' => 'x'])->assertStatus(422);

        $unpaid = $this->invoice(50000);
        $this->asRole('cashier')->post("/billing/invoices/{$unpaid->id}/void", [])->assertSessionHasErrors('reason');
        $this->asRole('cashier')->post("/billing/invoices/{$unpaid->id}/void", ['reason' => 'pasien batal'])->assertRedirect();
        $this->assertSame('void', $unpaid->fresh()->status);
    }

    public function test_cash_deposit_compares_expected_cash(): void
    {
        $inv = $this->invoice(100000);
        $this->payInvoice($inv, [['method' => 'tunai', 'amount' => 70000], ['method' => 'qris', 'amount' => 30000, 'reference' => 'Q1', 'confirmed' => 1]]);
        $this->asRole('cashier')->post('/billing/deposits', ['actual' => 65000])->assertRedirect();

        $d = \App\Models\CashDeposit::firstOrFail();
        $this->assertEquals(70000, $d->expected);   // hanya tunai
        $this->assertEquals(-5000, $d->actual - $d->expected);
        $this->asRole('cashier')->post('/billing/deposits', ['actual' => 1])->assertSessionHasErrors('actual');
    }

    public function test_no_delete_policy(): void
    {
        $p = $this->makePatient();
        $this->expectException(\LogicException::class);
        $p->delete();
    }

    public function test_changes_are_audited(): void
    {
        $p = $this->makePatient();
        $this->asRole('registration')->put("/patients/{$p->id}", ['name' => 'Budi S.', 'birth_date' => '1990-05-01', 'sex' => 'L']);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'patients', 'entity_id' => $p->id, 'action' => 'updated']);
    }

    public function test_menu_shows_only_permitted_modules(): void
    {
        $this->asRole('cashier')->get('/dashboard')->assertOk()->assertSee('Kasir')->assertDontSee('Rekam Medis');
        $this->asRole('registration')->get('/patients')->assertOk();
        $this->asRole('cashier')->get('/patients')->assertForbidden();
    }
}
