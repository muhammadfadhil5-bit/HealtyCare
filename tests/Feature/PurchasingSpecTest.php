<?php

namespace Tests\Feature;

use App\Core\Inventory\StockService;
use App\Core\Procurement\ProcurementService as S;
use App\Models\Entity;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Spec Purchasing, skenario uji §12. */
class PurchasingSpecTest extends TestCase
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
        $this->sup = Entity::for('suppliers')->newQuery()->create(['name' => 'PT Farma', 'payment_terms' => '30 hari', 'lead_time_days' => 7, 'is_active' => true]);
        $this->item = Entity::for('items')->newQuery()->create(['code' => 'PCT', 'name' => 'Paracetamol', 'category' => 'obat', 'price_sell' => 1000, 'is_active' => true]);
        Entity::for('supplier_prices')->newQuery()->create(['supplier_id' => $this->sup->id, 'item_id' => $this->item->id, 'price' => 10000,
            'valid_from' => today()->subMonth()->toDateString(), 'valid_to' => today()->addYear()->toDateString(), 'is_active' => true]);
    }

    private function u(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function po(float $qty, ?float $price = null, ?User $by = null)
    {
        $by ??= $this->u('purchasing');
        $this->actingAs($by)->post('/procurement/po', ['supplier_id' => $this->sup->id, 'lines' => [['item_id' => $this->item->id, 'qty' => $qty, 'unit_price' => $price]]])->assertSessionHasNoErrors();

        return Entity::for('purchase_orders')->newQuery()->orderByDesc('po_no')->firstOrFail();
    }

    private function submit($po, ?User $by = null)
    {
        $this->actingAs($by ?? $this->u('purchasing'))->post("/procurement/po/{$po->id}/ajukan")->assertSessionHasNoErrors();

        return $po->fresh();
    }

    public function test_1_2_below_and_at_limit(): void
    {
        $po = $this->submit($this->po(950)); // 9,5 jt
        $this->assertSame('approved', $po->status);
        $this->actingAs($this->u('purchasing'))->post("/procurement/po/{$po->id}/kirim")->assertSessionHasNoErrors();
        $this->assertSame('ordered', $po->fresh()->status);
        $this->assertSame('pending_finance', $this->submit($this->po(1000))->status); // tepat 10 jt
    }

    public function test_3_above_limit_two_stage(): void
    {
        $po = $this->submit($this->po(6000)); // 60 jt
        $this->actingAs($this->u('purchasing'))->post("/procurement/po/{$po->id}/kirim")->assertSessionHasErrors(['po' => 'PO belum disetujui dan tidak dapat dikirim ke supplier.']);
        $this->actingAs($this->u('finance'))->post("/procurement/po/{$po->id}/putuskan", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('pending_owner', $po->fresh()->status);
        $this->actingAs($this->u('owner'))->post("/procurement/po/{$po->id}/putuskan", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $po->fresh()->status);
    }

    public function test_4_owner_cannot_approve_own_po(): void
    {
        $owner = $this->u('owner');
        $po = $this->submit($this->po(2000, null, $owner), $owner);
        $this->actingAs($this->u('finance'))->post("/procurement/po/{$po->id}/putuskan", ['decision' => 'approve']);
        $this->actingAs($owner)->post("/procurement/po/{$po->id}/putuskan", ['decision' => 'approve'])->assertForbidden()->assertSee('Anda tidak dapat menyetujui PO yang Anda buat sendiri.');
        $this->assertSame('pending_owner', $po->fresh()->status);
    }

    public function test_5_locked_after_approval_and_audited(): void
    {
        $po = $this->submit($this->po(100));
        $line = DB::table('e_po_items')->where('po_id', $po->id)->first();
        $this->actingAs($this->u('purchasing'))->post("/procurement/po/{$po->id}/baris/{$line->id}", ['qty' => 100, 'unit_price' => 1])->assertForbidden();
        $this->assertEquals(10000, DB::table('e_po_items')->where('id', $line->id)->value('unit_price'));
        $this->assertDatabaseHas('audit_logs', ['entity' => 'purchase_orders', 'entity_id' => $po->id, 'action' => 'locked_edit_attempt']);
        $this->actingAs($this->u('purchasing'))->get("/e/po_items/{$line->id}/edit")->assertNotFound();
    }

    public function test_6_off_contract_needs_finance(): void
    {
        $po = $this->po(250, 12000); // 3 jt, harga beda
        $this->actingAs($this->u('purchasing'))->post("/procurement/po/{$po->id}/ajukan")->assertSessionHas('status', 'Harga Paracetamol berbeda dari kontrak. PO perlu persetujuan Finance.');
        $this->assertSame('pending_finance', $po->fresh()->status);
        $this->actingAs($this->u('finance'))->post("/procurement/po/{$po->id}/putuskan", ['decision' => 'approve']);
        $this->assertSame('approved', $po->fresh()->status);
    }

    private function ordered(float $qty)
    {
        $po = $this->submit($this->po($qty));
        $this->actingAs($this->u('purchasing'))->post("/procurement/po/{$po->id}/kirim");

        return $po->fresh();
    }

    private function receive($po, float $qty, float $price = 10000)
    {
        $line = DB::table('e_po_items')->where('po_id', $po->id)->first();

        return $this->actingAs($this->u('warehouse'))->post("/warehouse/po/{$po->id}/receive", ['invoice_no' => 'F-1',
            'lines' => [$line->id => ['qty' => $qty, 'unit_price' => $price, 'batch_no' => 'B1', 'expiry' => today()->addYear()->toDateString()]]]);
    }

    public function test_7_8_9_receipt_must_match(): void
    {
        $po = $this->ordered(100);
        $this->receive($po, 60)->assertSessionHasErrors(['lines' => 'Jumlah atau harga tidak sama dengan PO. Penerimaan ditolak.']);
        $this->receive($po, 120)->assertSessionHasErrors('lines');
        $this->receive($po, 100, 9000)->assertSessionHasErrors('lines');
        $this->assertSame(0.0, StockService::balance(null, $this->item->id));
        $this->receive($po, 100)->assertSessionHasNoErrors();
        $this->assertSame(100.0, StockService::balance(null, $this->item->id));
        $this->assertSame('received', $po->fresh()->status);
        $this->assertEquals(1000000, DB::table('payables')->where('po_id', $po->id)->value('amount'));
        $this->actingAs($this->u('finance'))->get('/finance/hutang')->assertOk()->assertSee($po->po_no);
    }

    public function test_10_no_receipt_without_po(): void
    {
        $this->actingAs($this->u('warehouse'))->post('/warehouse/receive', ['item_id' => $this->item->id, 'qty' => 5, 'batch_no' => 'X', 'expiry' => today()->addYear()->toDateString()])
            ->assertNotFound();
        $this->assertSame(0.0, StockService::balance(null, $this->item->id));
    }

    public function test_11_return_cuts_payable(): void
    {
        $po = $this->ordered(100);
        $this->receive($po, 100);
        $this->actingAs($this->u('warehouse'))->post('/warehouse/retur-supplier', ['item_id' => $this->item->id, 'batch_no' => 'B1', 'qty' => 500, 'reason' => 'Rusak'])
            ->assertSessionHasErrors(['qty' => 'Jumlah retur melebihi stok batch B1.']);
        $this->actingAs($this->u('warehouse'))->post('/warehouse/retur-supplier', ['item_id' => $this->item->id, 'batch_no' => 'B1', 'qty' => 10, 'reason' => 'Rusak'])->assertSessionHasNoErrors();
        $r = DB::table('supplier_returns')->first();
        foreach (range(1, 3) as $i) {
            $this->actingAs($this->u('purchasing'))->post("/procurement/retur/{$r->id}/lanjut")->assertSessionHasNoErrors();
        }
        $this->assertSame('dikonfirmasi', DB::table('supplier_returns')->value('status'));
        $p = DB::table('payables')->where('po_id', $po->id)->first();
        $this->assertEquals(900000, (float) $p->amount - (float) $p->paid_amount);
        $this->assertSame(90.0, StockService::balance(null, $this->item->id));
    }

    public function test_12_suggestion_creates_draft_po(): void
    {
        Entity::for('stock_levels')->newQuery()->create(['item_id' => $this->item->id, 'reorder_point' => 200, 'max_qty' => 500, 'is_active' => true]);
        StockService::receive(null, $this->item->id, 150, 'B0', today()->addYear()->toDateString(), 'adjustment');
        $this->actingAs($this->u('purchasing'))->post('/procurement/saran')->assertSessionHasNoErrors();
        $po = Entity::for('purchase_orders')->newQuery()->where('source', 'suggestion')->firstOrFail();
        $this->assertSame('draft', $po->status);
        $this->assertSame($this->sup->id, $po->supplier_id);
        $this->assertEquals(350, DB::table('e_po_items')->where('po_id', $po->id)->value('qty'));
        $this->assertSame(0, S::runSuggestions()); // tidak dobel: PO terbuka ikut dihitung
    }

    public function test_13_outlet_has_no_po_routes(): void
    {
        $this->assertNotContains('Procurement', config('erp.modules.local_base'));
        // Layanan outlet tidak pernah mengaktifkan Procurement: hanya modul cloud.
        $this->assertContains('Procurement', config('erp.modules.cloud'));
        $all = collect(array_keys(config('erp.services', [])))->flatMap(fn ($svc) => \App\Core\Outlet\ServiceCatalog::modulesFor([$svc]));
        $this->assertNotContains('Procurement', $all->all());
    }

    public function test_14_15_access(): void
    {
        $this->actingAs($this->u('purchasing'))->get('/emr')->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->u('purchasing')->id, 'action' => 'forbidden']);
        foreach (['marketing', 'hr'] as $role) {
            $this->actingAs($this->u($role))->get('/procurement')->assertForbidden();
        }
        // Keputusan pengguna: IT hanya melihat.
        $it = $this->u('it');
        $this->actingAs($it)->get('/procurement')->assertOk();
        $this->actingAs($it)->post('/procurement/po', ['supplier_id' => $this->sup->id, 'lines' => [['item_id' => $this->item->id, 'qty' => 1]]])->assertForbidden();
        $this->actingAs($it)->get('/e/suppliers/create')->assertForbidden();
    }

    public function test_16_ga_request_becomes_po(): void
    {
        $ga = $this->u('ga');
        $this->actingAs($ga)->post('/procurement/permintaan', ['description' => 'Kertas A4', 'qty' => 10, 'reason' => 'ATK'])->assertSessionHasNoErrors();
        $pr = DB::table('purchase_requests')->firstOrFail();
        $this->assertSame('ga', $pr->source);
        $this->actingAs($this->u('purchasing'))->get('/procurement/po/baru?pr[]='.$pr->id)->assertOk()->assertSee('Kertas A4');
        $this->actingAs($this->u('purchasing'))->post('/procurement/po', ['supplier_id' => $this->sup->id, 'lines' => [['description' => 'Kertas A4', 'qty' => 10, 'unit_price' => 50000, 'request_id' => $pr->id]]])->assertSessionHasNoErrors();
        $po = Entity::for('purchase_orders')->newQuery()->firstOrFail();
        $this->assertSame('diproses', DB::table('purchase_requests')->value('status'));
        $this->actingAs($ga)->get('/procurement/permintaan')->assertOk()->assertSee($po->po_no);
    }

    public function test_pages_render(): void
    {
        $po = $this->ordered(10);
        foreach (['/procurement', '/procurement/po', '/procurement/po/baru', "/procurement/po/{$po->id}", "/procurement/po/{$po->id}/cetak", '/procurement/pr', '/procurement/saran',
            '/procurement/retur', '/procurement/evaluasi', '/e/suppliers', '/e/supplier_prices', '/dashboard'] as $url) {
            $this->actingAs($this->u('purchasing'))->get($url)->assertOk();
        }
        $this->actingAs($this->u('warehouse'))->get('/warehouse')->assertOk();
        $this->actingAs($this->u('warehouse'))->get("/warehouse/po/{$po->id}")->assertOk();
        $this->actingAs($this->u('warehouse'))->get('/e/stock_levels')->assertOk();
        $this->actingAs($this->u('finance'))->get('/finance')->assertOk()->assertSee('Persetujuan PO');
    }
}
