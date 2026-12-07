<?php

namespace Tests\Feature;

use App\Core\Billing\BillingService;
use App\Core\Inventory\StockService;
use App\Models\Consultation;
use App\Models\Dispensing;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\PosSale;
use App\Models\StockMovement;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Tests\LocalTestCase;

class LocalLogicTest extends LocalTestCase
{
    private function item(string $name, float $price): Entity
    {
        return Entity::for('items')->newQuery()->create(['code' => strtoupper(substr($name, 0, 4)).rand(100, 999), 'name' => $name, 'category' => 'obat', 'price_sell' => $price, 'min_stock' => 5, 'is_active' => true]);
    }

    private function stock(Entity $i, float $qty, string $batch = 'B1', string $exp = '2030-01-01'): void
    {
        StockService::receive($this->outlet->id, $i->id, $qty, $batch, $exp, 'distribution_in');
    }

    public function test_stock_is_fefo_and_blocks_oversell(): void
    {
        $i = $this->item('Amoxicillin', 3000);
        $this->stock($i, 10, 'LATE', '2031-01-01');
        $this->stock($i, 5, 'EARLY', '2029-01-01');

        $taken = StockService::issue($this->outlet->id, $i->id, 8, 'dispense');
        $this->assertSame('EARLY', $taken[0]['batch_no']);
        $this->assertSame(5.0, (float) $taken[0]['qty']);
        $this->assertSame('LATE', $taken[1]['batch_no']);
        $this->assertSame(7.0, StockService::balance($this->outlet->id, $i->id));

        try {
            StockService::issue($this->outlet->id, $i->id, 100, 'dispense');
            $this->fail('harus gagal');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame(7.0, StockService::balance($this->outlet->id, $i->id));
    }

    public function test_stock_ledger_is_immutable(): void
    {
        $i = $this->item('Vit C', 1000);
        $this->stock($i, 5);
        $this->expectException(\LogicException::class);
        StockMovement::first()->delete();
    }

    private function rxVisit(): array
    {
        $p = $this->makePatient();
        $doc = User::where('role', 'doctor')->first();
        $v = Visit::create(['outlet_id' => $this->outlet->id, 'patient_id' => $p->id, 'visit_date' => today(), 'poli' => 'umum', 'queue_no' => 1, 'status' => 'done', 'doctor_id' => $doc->id]);
        $nebul = Tariff::where('code', 'TND-NEBUL')->first();
        $c = Consultation::create(['visit_id' => $v->id, 'doctor_id' => $doc->id, 'status' => 'final',
            'procedures' => [['tariff_id' => $nebul->id, 'qty' => 1]],
            'prescriptions' => [['drug_name' => 'Paracetamol', 'dosage' => '3x1', 'qty' => 10, 'instruction' => 'sesudah makan']]]);

        return [$v, BillingService::createForVisit($v, $c), $doc];
    }

    /** Spec Farmasi Klinik: obat masuk tagihan saat Selesai Periksa; farmasi hanya menyiapkan setelah Lunas. */
    public function test_pharmacy_dispense_after_paid_reduces_stock_and_bills(): void
    {
        [$v, $inv] = $this->rxVisit();
        $it = $this->item('Paracetamol', 1000);
        $this->stock($it, 100);
        $d = \App\Core\Pharmacy\PharmacyService::fromConsultation($v, $v->consultation, $inv);
        $this->assertSame('awaiting_validation', $d->status);
        $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/siapkan")->assertSessionHasErrors('prepare'); // belum lunas
        $this->payInvoice($inv, [['method' => 'tunai', 'amount' => $inv->fresh()->remaining]]);
        $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/siapkan");
        $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/selesai")->assertSessionHasNoErrors();
        $this->assertSame(90.0, StockService::balance($this->outlet->id, $it->id));
        $this->assertSame('ready', $d->fresh()->status);
    }

    public function test_doctor_fee_generated_automatically_when_paid(): void
    {
        [$v, $inv, $doc] = $this->rxVisit();
        Entity::for('doctor_fee_rules')->newQuery()->create(['doctor_id' => '*', 'tariff_code' => 'TND-NEBUL', 'fee_type' => 'percent', 'value' => 30, 'is_active' => true]);

        $this->payInvoice($inv, [['method' => 'qris', 'amount' => $inv->fresh()->remaining, 'reference' => 'Q9', 'confirmed' => 1]]);

        $fees = Entity::for('doctor_fees')->newQuery()->get();
        $this->assertCount(1, $fees);
        $this->assertEquals(18000, $fees[0]->amount);   // 30% x 60.000
        $this->assertSame((string) $doc->id, $fees[0]->doctor_id);
    }

    public function test_pos_split_payment_void_restores_stock_and_deposit_counts_cash(): void
    {
        $i = $this->item('Masker', 2000);
        $this->stock($i, 50);

        $this->asRole('cashier')->post('/pos/sales', ['lines' => [['item_id' => $i->id, 'qty' => 3]], 'pay' => [['method' => 'tunai', 'amount' => 5000], ['method' => 'qris', 'amount' => 1000]]])->assertRedirect();
        $sale = PosSale::firstOrFail();
        $this->assertEquals(6000, $sale->total);
        $this->assertSame(47.0, StockService::balance($this->outlet->id, $i->id));

        $this->asRole('cashier')->post('/billing/deposits', ['actual' => 5000]);
        $this->assertEquals(5000, \App\Models\CashDeposit::firstOrFail()->expected);   // tunai bersih POS

        $this->asRole('cashier')->post("/pos/sales/{$sale->id}/void", ['reason' => 'salah'])->assertForbidden();
        $this->asRole('owner')->post("/pos/sales/{$sale->id}/void", ['reason' => 'salah input'])->assertRedirect();
        $this->assertSame('void', $sale->fresh()->status);
        $this->assertSame(50.0, StockService::balance($this->outlet->id, $i->id));
        $this->assertDatabaseCount('pos_sales', 1);   // penjualan asli tidak dihapus
    }

    public function test_pos_rejects_underpayment_and_oversell(): void
    {
        $i = $this->item('Alkohol', 5000);
        $this->stock($i, 2);
        $this->asRole('cashier')->post('/pos/sales', ['lines' => [['item_id' => $i->id, 'qty' => 1]], 'pay' => [['method' => 'tunai', 'amount' => 1000]]])->assertStatus(422);
        $this->asRole('cashier')->post('/pos/sales', ['lines' => [['item_id' => $i->id, 'qty' => 5]], 'pay' => [['method' => 'tunai', 'amount' => 50000]]])->assertStatus(422);
        $this->assertSame(2.0, StockService::balance($this->outlet->id, $i->id));
        $this->assertSame(0, PosSale::count());
    }

    public function test_gps_attendance_geofence(): void
    {
        $this->outlet->update(['latitude' => -6.2000000, 'longitude' => 106.8166660, 'geofence_m' => 100]);

        $this->asRole('doctor')->post('/attendance/check-in', ['latitude' => -6.2001, 'longitude' => 106.8167])->assertRedirect();
        $this->asRole('doctor')->post('/attendance/check-in', ['latitude' => -6.2001, 'longitude' => 106.8167])->assertStatus(409);
        $this->asRole('doctor')->post('/attendance/check-out', ['latitude' => -6.2001, 'longitude' => 106.8167])->assertRedirect();
        $this->assertNotNull(Entity::for('attendance_logs')->newQuery()->first()->check_out);

        $this->asRole('nurse')->post('/attendance/check-in', ['latitude' => -6.3, 'longitude' => 106.9])->assertStatus(422);   // jauh dari outlet
    }

    public function test_odontogram_uses_latest_record_and_keeps_history(): void
    {
        $this->scheduleDoctor(\App\Models\User::where('role', 'doctor')->firstOrFail(), 'gigi');
        $p = $this->makePatient();
        $this->asRole('doctor')->post("/dental/{$p->id}/record", ['tooth_no' => 16, 'condition' => 'karies'])->assertRedirect();
        $this->asRole('doctor')->post("/dental/{$p->id}/record", ['tooth_no' => 16, 'condition' => 'tambalan'])->assertRedirect();
        $this->asRole('doctor')->post("/dental/{$p->id}/record", ['tooth_no' => 99, 'condition' => 'karies'])->assertSessionHasErrors('tooth_no');

        $this->assertSame(2, Entity::for('tooth_records')->newQuery()->count());
        $this->asRole('doctor')->get("/dental?patient={$p->id}")->assertOk()->assertSee('tambalan');
    }

    public function test_package_sessions_run_out(): void
    {
        $p = $this->makePatient();
        $pkg = Entity::for('packages')->newQuery()->create(['code' => 'FACIAL5', 'name' => 'Facial 5x', 'price' => 500000, 'sessions' => 2, 'is_active' => true]);
        $this->asRole('registration')->post('/packages', ['patient_id' => $p->id, 'package_id' => $pkg->id, 'charge' => 0])->assertRedirect();
        $sale = Entity::for('package_sales')->newQuery()->firstOrFail();

        $this->asRole('registration')->post("/packages/{$sale->id}/use")->assertRedirect();
        $this->asRole('registration')->post("/packages/{$sale->id}/use")->assertRedirect();
        $this->assertSame('habis', $sale->fresh()->status);
        $this->asRole('registration')->post("/packages/{$sale->id}/use")->assertStatus(409);
    }

    public function test_generic_entity_pages_follow_permissions_and_mode(): void
    {
        $this->asRole('doctor')->get('/e/anc_visits')->assertStatus(404);   // modul Kia tidak aktif di tes ini
        $this->asRole('cashier')->get('/e/suppliers')->assertStatus(404);   // entitas khusus cloud
        $this->asRole('registration')->get('/e/package_sales')->assertOk();
        $this->asRole('cashier')->get('/e/package_sales')->assertForbidden();
    }
}
