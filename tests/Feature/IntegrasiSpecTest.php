<?php

namespace Tests\Feature;

use App\Core\Finance\AutoJournal;
use App\Core\Integration\Handoffs;
use App\Core\Integration\IntegrationService as I;
use App\Core\Procurement\ProcurementService;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\Tariff;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spec Integrasi Antar Departemen, skenario uji §11 (sisi cloud). */
class IntegrasiSpecTest extends TestCase
{
    use RefreshDatabase;

    private $sup;

    private $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        config(['erp.mode' => 'cloud']);
        $this->travelTo(Carbon::parse('2026-12-07 10:00'));
        $this->sup = Entity::for('suppliers')->newQuery()->create(['name' => 'PT Farma', 'payment_terms' => '30 hari', 'lead_time_days' => 7, 'is_active' => true]);
        $this->item = Entity::for('items')->newQuery()->create(['code' => 'PCT', 'name' => 'Paracetamol', 'category' => 'obat', 'price_sell' => 1000, 'is_active' => true]);
    }

    private function u(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function outlet(string $name, ?string $seen = null): Outlet
    {
        return Outlet::create(['code' => Str::upper(Str::random(4)), 'name' => $name, 'classification' => 'pratama', 'services' => ['rawat_jalan'], 'status' => 'active',
            'last_seen_at' => $seen, 'sync_key_hash' => Outlet::hashToken("key-$name")]);
    }

    private function orderedPo(float $qty, float $price)
    {
        $this->actingAs($this->u('purchasing'))->post('/procurement/po', ['supplier_id' => $this->sup->id, 'lines' => [['item_id' => $this->item->id, 'qty' => $qty, 'unit_price' => $price]]]);
        $po = Entity::for('purchase_orders')->newQuery()->orderByDesc('po_no')->firstOrFail();
        $po->update(['status' => 'ordered']);

        return $po;
    }

    public function test_1_deposit_reconciliation(): void
    {
        $o = $this->outlet('Klinik A', '2026-12-07 09:00');
        $mk = fn ($cashier, $day, $actual) => \App\Models\CashDeposit::create(['outlet_id' => $o->id, 'cashier_id' => $cashier, 'business_date' => $day, 'expected' => $actual, 'actual' => $actual, 'finance_status' => 'waiting']);
        AutoJournal::run(); // pembayaran data demo dijurnal (R2 cocok)
        $a = $mk($this->u('cashier')->id, '2026-12-05', 5000000);
        $this->actingAs($this->u('finance'))->post(route('finance.deposits.receive', $a), ['bank_amount' => 5000000])->assertSessionHasNoErrors();
        I::reconcile('2026-12');
        $this->assertEquals(0, DB::table('reconciliation_items')->where('code', 'R1')->where('scope', "{$o->id}|2026-12-05")->value('diff'));
        $b = $mk($this->u('owner')->id, '2026-12-06', 5000000);
        $this->actingAs($this->u('finance'))->post(route('finance.deposits.receive', $b), ['bank_amount' => 4950000, 'reason' => 'Uang kurang'])->assertSessionHasNoErrors();
        I::reconcile('2026-12');
        $this->assertEquals(50000, DB::table('reconciliation_items')->where('code', 'R1')->where('scope', "{$o->id}|2026-12-06")->value('diff'));
        $this->actingAs($this->u('finance'))->get(route('finance.reconcile', ['period' => '2026-12']))->assertOk()->assertSee('Masih ada 1 selisih rekonsiliasi tanpa keterangan.');
    }

    public function test_3_voided_fee_not_in_slip_and_no_other_path(): void
    {
        $doc = User::create(['name' => 'dr. Andi', 'email' => 'andi@demo.test', 'password' => 'password', 'role' => 'doctor', 'is_active' => true]);
        Entity::for('employees')->newQuery()->create(['nip' => 'D1', 'name' => 'dr. Andi', 'base_salary' => 5000000, 'user_id' => (string) $doc->id, 'status' => 'aktif', 'is_active' => true]);
        $ok = Entity::for('doctor_fees')->newQuery()->create(['doctor_id' => (string) $doc->id, 'doctor_name' => 'dr. Andi', 'invoice_number' => 'INV-1', 'amount' => 70000, 'status' => 'unpaid', 'is_active' => true]);
        Entity::for('doctor_fees')->newQuery()->create(['doctor_id' => (string) $doc->id, 'doctor_name' => 'dr. Andi', 'invoice_number' => 'INV-2', 'amount' => 50000, 'status' => 'unpaid', 'is_active' => true]);
        \App\Core\Billing\DoctorFeeService::cancelForInvoice(new \App\Models\Invoice(['number' => 'INV-2']));
        // belum disahkan Finance → tidak masuk slip
        \App\Core\Hr\PayrollService::run('2026-12');
        $this->assertEquals(0, DB::table('e_payslips')->value('fee_total'));
        $this->actingAs($this->u('finance'))->post(route('finance.fees.verify'), ['period' => '2026-12'])->assertSessionHasNoErrors();
        $this->actingAs($this->u('hr'))->post('/payroll/run', ['period' => '2026-12', 'recalc' => 1]);
        $this->assertEquals(70000, DB::table('e_payslips')->value('fee_total'));
        $this->assertSame((string) DB::table('e_payslips')->value('id'), (string) $ok->fresh()->payslip_id);
        $this->actingAs($this->u('finance'))->post('/finance/doctor-fees/pay', ['doctor_id' => (string) $doc->id])->assertNotFound();
    }

    public function test_4_5_payable_on_receipt_and_return_cuts_it(): void
    {
        $po = $this->orderedPo(750, 10000); // Rp7.500.000
        $line = DB::table('e_po_items')->where('po_id', $po->id)->first();
        $this->actingAs($this->u('warehouse'))->post("/warehouse/po/{$po->id}/receive", ['invoice_no' => 'F-1',
            'lines' => [$line->id => ['qty' => 750, 'unit_price' => 10000, 'batch_no' => 'B1', 'expiry' => today()->addYear()->toDateString()]]])->assertSessionHasNoErrors();
        $this->assertEquals(7500000, DB::table('payables')->where('po_id', $po->id)->value('amount'));
        $this->assertDatabaseHas('handoffs', ['type' => 'H7', 'to_role' => 'finance', 'status' => 'menunggu']);
        $this->assertSame(0, AutoJournal::run()['payables']); // AutoJournal hanya memeriksa
        // 5: retur Rp500.000 dikonfirmasi
        $id = ProcurementService::requestReturn(['item_id' => $this->item->id, 'batch_no' => 'B1', 'qty' => 50, 'reason' => 'Rusak'], $this->u('warehouse'));
        foreach (range(1, 3) as $i) {
            ProcurementService::advanceReturn($id, $this->u('purchasing'));
        }
        $this->assertEquals(7000000, DB::table('payables')->where('po_id', $po->id)->value('amount'));
        I::reconcile('2026-12');
        $this->assertEquals(0, DB::table('reconciliation_items')->where('code', 'R6')->value('diff'));
        $this->assertEquals(0, DB::table('reconciliation_items')->where('code', 'R5')->value('diff'));
    }

    public function test_6_ga_request_shows_po_status(): void
    {
        $ga = $this->u('ga');
        $this->actingAs($ga)->post('/procurement/permintaan', ['description' => 'ATK', 'qty' => 10])->assertSessionHasNoErrors();
        $pr = DB::table('purchase_requests')->first();
        Handoffs::refresh();
        $this->assertDatabaseHas('handoffs', ['type' => 'H11', 'to_role' => 'purchasing', 'status' => 'menunggu']);
        $po = $this->orderedPo(1, 50000);
        DB::table('purchase_requests')->where('id', $pr->id)->update(['po_id' => $po->id, 'status' => 'diproses']);
        $po->update(['status' => 'received']);
        Handoffs::refresh();
        $this->assertDatabaseHas('handoffs', ['type' => 'H11', 'status' => 'selesai']);
        $this->assertDatabaseHas('handoffs', ['type' => 'H12', 'to_role' => 'ga']);
        $this->actingAs($ga)->get(route('procurement.pr.mine'))->assertOk()->assertSee($po->po_no)->assertSee('Diterima');
    }

    public function test_7_tariff_needs_finance_and_purchasing_forbidden(): void
    {
        $t = Tariff::firstOrFail();
        $old = (float) $t->price;
        $this->actingAs($this->u('operations'))->put(route('billing.tariffs.update', $t), ['price' => 99000, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame($old, (float) $t->fresh()->price);
        Handoffs::refresh();
        $this->assertDatabaseHas('handoffs', ['type' => 'H16', 'to_role' => 'finance', 'status' => 'menunggu']);
        $this->actingAs($this->u('finance'))->post(route('billing.tariffs.decide', DB::table('tariff_changes')->value('id')), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(99000.0, (float) $t->fresh()->price);
        $this->actingAs($this->u('purchasing'))->put(route('billing.tariffs.update', $t), ['price' => 1, 'is_active' => 1])->assertForbidden();
    }

    public function test_8_close_blocked_until_all_outlets_synced(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10'));
        DB::table('outlets')->update(['complete_until' => '2027-01-02 08:00', 'outbox_pending' => 0]); // outlet demo sudah lengkap
        $a = $this->outlet('Klinik A');
        $b = $this->outlet('Klinik B');
        DB::table('outlets')->whereIn('id', [$a->id, $b->id])->update(['created_at' => '2026-12-01']);
        $a->forceFill(['complete_until' => '2027-01-01 08:00', 'outbox_pending' => 0])->save();
        $b->forceFill(['complete_until' => '2026-12-27 20:00', 'outbox_pending' => 0])->save(); // offline 28–31 Des
        $this->actingAs($this->u('finance'))->post(route('finance.closing.close'), ['period' => '2026-12'])
            ->assertSessionHasErrors(['period' => 'Periode Desember 2026 belum bisa ditutup. Outlet berikut belum sinkron: Klinik B.']);
        $this->actingAs($this->u('finance'))->get(route('finance.closing'))->assertSee('Belum sinkron: Klinik B');
        // Klinik B menyala, mengirim data (antrean habis) → bisa ditutup
        $this->postJson('/api/sync/push', ['records' => [['entity' => 'e_stock_requests', 'entity_id' => (string) Str::uuid(), 'version' => 1, 'payload' => ['id' => (string) Str::uuid()]]], 'outbox_pending' => 0],
            ['X-Outlet-Key' => 'key-Klinik B'])->assertOk();
        $this->assertDatabaseHas('outlet_sync_status', ['outlet_id' => $b->id, 'entity' => 'e_stock_requests']);
        $this->actingAs($this->u('finance'))->post(route('finance.closing.close'), ['period' => '2026-12', 'reason' => 'Semua outlet sudah lengkap'])->assertSessionHasNoErrors();
    }

    public function test_10_stuck_payroll_red_on_top_of_my_tasks(): void
    {
        DB::table('e_payslips')->insert(['id' => (string) Str::uuid(), 'period' => '2026-11', 'net' => 1000, 'status' => 'menunggu', 'is_active' => true, 'version' => 0,
            'created_at' => '2026-12-02 09:00', 'updated_at' => '2026-12-02 09:00']);
        DB::table('tariff_changes')->insert(['id' => (string) Str::uuid(), 'type' => 'update', 'data' => '{"name":"Konsultasi"}', 'status' => 'pending', 'requested_by' => $this->u('operations')->id,
            'created_at' => now(), 'updated_at' => now()]);
        $res = $this->actingAs($this->u('finance'))->get('/tugas-saya')->assertOk();
        $html = $res->getContent();
        $this->assertTrue(strpos($html, 'Payroll 2026-11') < strpos($html, 'Perubahan tarif: Konsultasi'));
        $res->assertSee('Lewat batas');
        $this->actingAs($this->u('finance'))->get('/dashboard')->assertSee('data-handoff-alert', false)->assertSee('lewat batas waktu');
    }

    public function test_11_cross_department_403(): void
    {
        foreach (['/payroll', '/procurement', '/warehouse'] as $url) {
            $this->actingAs($this->u('marketing'))->get($url)->assertForbidden();
        }
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'forbidden')->count());
        $this->actingAs($this->u('marketing'))->get('/e/items/create')->assertForbidden();
        $this->actingAs($this->u('warehouse'))->put("/e/items/{$this->item->id}", ['code' => 'X', 'name' => 'X'])
            ->assertForbidden()->assertSee('Data ini dikelola oleh Purchasing. Anda hanya dapat melihat.');
    }

    public function test_12_unapproved_package_cannot_be_sold(): void
    {
        $this->actingAs($this->u('marketing'))->post('/e/packages', ['code' => 'PKG1', 'name' => 'Paket Facial', 'price' => 400000, 'sessions' => 4])->assertRedirect();
        $pkg = Entity::for('packages')->newQuery()->firstOrFail();
        $this->assertSame('pending', $pkg->approval_status);
        $this->assertFalse(I::packageSellable($pkg));
        Handoffs::refresh();
        $this->assertDatabaseHas('handoffs', ['type' => 'H17', 'to_role' => 'finance']);
        $this->actingAs($this->u('finance'))->post(route('finance.packages.decide', $pkg->id), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertTrue(I::packageSellable($pkg->fresh()));
        $this->actingAs($this->u('finance'))->post('/e/packages', ['code' => 'PKG2', 'name' => 'X', 'price' => 1, 'sessions' => 1])->assertForbidden();
    }

    public function test_13_ga_asset_becomes_fixed_asset(): void
    {
        $ac = Entity::for('ga_assets')->newQuery()->create(['code' => 'AC1', 'name' => 'AC Ruang Tunggu', 'location' => 'Lobi', 'condition' => 'baik', 'is_active' => true]);
        $this->actingAs($this->u('ga'))->post(route('ga.assets.propose', $ac->id), ['location' => 'Lobi', 'pic' => 'Pak Budi'])->assertSessionHasNoErrors();
        Handoffs::refresh();
        $this->assertDatabaseHas('handoffs', ['type' => 'H15', 'to_role' => 'finance', 'status' => 'menunggu']);
        $this->actingAs($this->u('finance'))->post(route('finance.assets.decide', $ac->id), ['decision' => 'confirm', 'cost' => 8000000, 'life_months' => 60])->assertSessionHasNoErrors();
        $fa = Entity::for('fixed_assets')->newQuery()->where('ga_asset_id', $ac->id)->firstOrFail();
        $this->assertEquals(8000000, $fa->cost);
        $this->assertSame(0, AutoJournal::depreciate('2026-12'));
        $this->assertSame(1, AutoJournal::depreciate('2027-01'));
        $this->assertEquals(133333.33, DB::table('e_journals')->where('journal_no', 'DEP-2027-01-FA-AC1')->value('amount'));
    }

    public function test_pages_render(): void
    {
        foreach (['finance.packages', 'finance.assets', 'finance.reconcile', 'finance.fees', 'finance.closing'] as $r) {
            $this->actingAs($this->u('finance'))->get(route($r))->assertOk();
        }
        $this->actingAs($this->u('ga'))->get(route('ga.assets'))->assertOk();
        $this->actingAs($this->u('owner'))->get('/dashboard')->assertOk();
        $this->actingAs($this->u('cashier'))->get('/tugas-saya')->assertOk()->assertSee('Tidak ada tugas');
    }
}
