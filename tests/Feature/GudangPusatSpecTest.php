<?php

namespace Tests\Feature;

use App\Core\Inventory\StockService;
use App\Core\Inventory\WarehouseService as W;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Spec Gudang Pusat, skenario uji §12 (sisi cloud). */
class GudangPusatSpecTest extends TestCase
{
    use RefreshDatabase;

    private $item;

    private Outlet $a;

    private Outlet $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        config(['erp.mode' => 'cloud']);
        $this->item = Entity::for('items')->newQuery()->create(['code' => 'PCT', 'name' => 'Paracetamol', 'category' => 'obat', 'price_sell' => 1000, 'price_buy' => 500, 'is_active' => true]);
        $this->a = Outlet::create(['code' => 'A', 'name' => 'Outlet A', 'classification' => 'apotek', 'services' => ['pos_apotek'], 'status' => 'active']);
        $this->b = Outlet::create(['code' => 'B', 'name' => 'Outlet B', 'classification' => 'apotek', 'services' => ['pos_apotek'], 'status' => 'active']);
    }

    private function u(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function wh()
    {
        return $this->actingAs($this->u('warehouse'));
    }

    private function stock(float $qty, string $batch, int $days): void
    {
        StockService::receive(null, $this->item->id, $qty, $batch, now()->addDays($days)->toDateString(), 'receipt_supplier');
    }

    public function test_1_no_receipt_without_po(): void
    {
        $this->wh()->post('/warehouse/receive', ['item_id' => $this->item->id, 'qty' => 10])->assertNotFound();
        $this->assertSame(0.0, StockService::balance(null, $this->item->id));
    }

    public function test_2_fefo(): void
    {
        $this->stock(50, 'A', 120);
        $this->stock(100, 'B', 300);
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 70])->assertSessionHasNoErrors();
        $rows = Entity::for('distributions')->newQuery()->get()->pluck('qty', 'batch_no')->map(fn ($v) => (float) $v)->all();
        $this->assertSame(['A' => 50.0, 'B' => 20.0], $rows);
        $this->assertSame('prepared', Entity::for('distributions')->newQuery()->value('status'));
    }

    public function test_3_4_expired_and_near_expiry(): void
    {
        StockService::receive(null, $this->item->id, 10, 'X', now()->subDay()->toDateString(), 'receipt_supplier');
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 5])->assertSessionHasErrors(['stock' => 'Stok tidak cukup (tersedia 0, diminta 5).']);
        $this->stock(10, 'N', 20);
        $ed = now()->addDays(20)->toDateString();
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 5])
            ->assertSessionHasErrors(['stock' => "Batch N kedaluwarsa $ed (kurang dari 30 hari) dan tidak dapat didistribusikan."]);
        $this->stock(10, 'OK', 200);
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 5])->assertSessionHasNoErrors();
        $this->assertSame('OK', Entity::for('distributions')->newQuery()->value('batch_no'));
    }

    public function test_5_partial_then_send_rest(): void
    {
        $this->stock(40, 'A', 200);
        $q = Entity::for('stock_requests')->newQuery()->create(['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 100, 'status' => 'requested', 'is_active' => true]);
        $this->wh()->post("/warehouse/requests/{$q->id}/fulfill")->assertSessionHas('status', 'Stok tersedia 40; dikirim sebagian, sisa 60 menunggu stok.');
        $this->assertSame('partial', $q->fresh()->status);
        $this->assertEquals(40, $q->fresh()->fulfilled_qty);
        $this->stock(100, 'B', 200);
        $this->wh()->post("/warehouse/requests/{$q->id}/fulfill")->assertSessionHasNoErrors();
        $this->assertSame('fulfilled', $q->fresh()->status);
        // tolak dengan alasan
        $r = Entity::for('stock_requests')->newQuery()->create(['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 5, 'status' => 'requested', 'is_active' => true]);
        $this->wh()->post("/warehouse/requests/{$r->id}/reject", ['reason' => 'Belum jadwal'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $r->fresh()->status);
    }

    public function test_6_in_transit_and_late(): void
    {
        $this->stock(50, 'A', 200);
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 10]);
        $no = Entity::for('distributions')->newQuery()->value('dist_no');
        $this->wh()->post("/warehouse/distribusi/$no/kirim", ['courier' => 'Pak Joko', 'tracking_no' => 'R-1'])->assertSessionHasNoErrors();
        $d = Entity::for('distributions')->newQuery()->first();
        $this->assertSame('sent', $d->status);
        $this->wh()->get('/warehouse/distribusi')->assertOk()->assertSee('Dalam perjalanan')->assertSee('Pak Joko');
        $this->assertFalse(W::isLate($d));
        $d->update(['shipped_at' => now()->subDays(4)->toDateString()]);
        $this->assertTrue(W::isLate($d->fresh()));
        $this->wh()->get('/warehouse/distribusi')->assertSee('&gt; 3 hari', false);
    }

    public function test_7_difference_resend(): void
    {
        $this->stock(200, 'A', 200);
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 100]);
        $d = Entity::for('distributions')->newQuery()->first();
        // hasil penerimaan outlet tersinkron: 95 diterima, 2 rusak
        $d->update(['status' => 'received_diff', 'received_qty' => 95, 'damaged_qty' => 2, 'diff_note' => 'kurang 5, rusak 2']);
        $this->wh()->post("/warehouse/distribusi/{$d->id}/selisih", ['action' => 'resend'])->assertSessionHasNoErrors();
        $this->assertSame('diff_resolved', $d->fresh()->status);
        $this->assertEquals(7, Entity::for('distributions')->newQuery()->where('dist_no', '!=', $d->dist_no)->sum('qty'));
        $this->assertSame(93.0, StockService::balance(null, $this->item->id));
    }

    public function test_8_transfer_via_central_one_number(): void
    {
        StockService::receive($this->a->id, $this->item->id, 30, 'T1', now()->addYear()->toDateString(), 'distribution_in');
        $this->wh()->post('/warehouse/transfer', ['outlet_id' => $this->a->id, 'to_outlet_id' => $this->b->id, 'item_id' => $this->item->id, 'qty' => 10])->assertSessionHasNoErrors();
        $t = Entity::for('stock_transfers')->newQuery()->firstOrFail();
        $this->wh()->post("/warehouse/transfer/{$t->id}/putuskan", ['decision' => 'approve'])->assertSessionHasErrors(['approve' => W::SELF_APPROVE]);
        $other = User::create(['name' => 'Gudang 2', 'email' => 'wh2@demo.test', 'password' => 'password', 'role' => 'warehouse']);
        $this->actingAs($other)->post("/warehouse/transfer/{$t->id}/putuskan", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->wh()->post("/warehouse/transfer/{$t->id}/lanjut");
        $this->assertSame(20.0, StockService::balance($this->a->id, $this->item->id));
        $this->wh()->post("/warehouse/transfer/{$t->id}/lanjut");
        $this->assertSame(10.0, StockService::balance(null, $this->item->id));
        $this->wh()->post("/warehouse/transfer/{$t->id}/lanjut");
        $this->assertSame(0.0, StockService::balance(null, $this->item->id));
        $dist = Entity::for('distributions')->newQuery()->where('outlet_id', $this->b->id)->firstOrFail();
        $this->assertSame($t->transfer_no, $dist->transfer_no);
        // outlet B menerima
        StockService::receive($this->b->id, $this->item->id, 10, $dist->batch_no, $dist->expiry, 'distribution_in', 'distribution', $dist->dist_no);
        $dist->update(['status' => 'received']);
        W::onDistributionReceived($dist);
        $this->assertSame('done', $t->fresh()->status);
        $this->assertSame(10.0, StockService::balance($this->b->id, $this->item->id));
        $this->assertSame(4, DB::table('stock_movements')->where('ref_id', $t->transfer_no)->count() + DB::table('stock_movements')->where('ref_id', $dist->dist_no)->where('type', 'distribution_in')->count() - 1);
        $this->wh()->get("/warehouse/distribusi/{$t->transfer_no}/cetak")->assertOk()->assertSee('Dokumen Mutasi');
    }

    public function test_9_return_quarantine_then_disposal(): void
    {
        $r = Entity::for('stock_returns')->newQuery()->create(['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'batch_no' => 'R1', 'qty' => 5, 'reason' => 'rusak', 'status' => 'returned', 'is_active' => true]);
        $this->wh()->post("/warehouse/returns/{$r->id}/accept")->assertSessionHasNoErrors();
        $this->assertSame('quarantine', $r->fresh()->status);
        $this->assertSame(0.0, StockService::balance(null, $this->item->id));
        $this->assertSame(5.0, StockService::balance(null, $this->item->id, W::QUARANTINE));
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 1])->assertSessionHasErrors('stock');
        $this->wh()->post("/warehouse/returns/{$r->id}/decide", ['decision' => 'disposal'])->assertSessionHasNoErrors();
        $this->assertSame('to_disposal', $r->fresh()->status);
        $this->assertDatabaseHas('disposals', ['batch_no' => 'R1', 'location' => 'quarantine', 'status' => 'pending']);
    }

    public function test_10_opname_freezes_and_applies(): void
    {
        $this->stock(50, 'A', 200);
        $this->wh()->post('/warehouse/opname/mulai')->assertSessionHasNoErrors();
        $this->wh()->post('/warehouse/distribute', ['outlet_id' => $this->a->id, 'item_id' => $this->item->id, 'qty' => 1])->assertSessionHasErrors(['stock' => W::FROZEN]);
        $op = DB::table('warehouse_opnames')->first();
        $this->wh()->get('/warehouse/stok')->assertSee('Gudang sedang opname');
        $this->wh()->post("/warehouse/opname/{$op->id}/hitung", ['actual' => [0 => 47], 'finish' => 1])->assertSessionHasNoErrors();
        $this->wh()->post("/warehouse/opname/{$op->id}/putuskan", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->u('finance'))->post("/warehouse/opname/{$op->id}/putuskan", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(47.0, StockService::balance(null, $this->item->id));
        $this->assertDatabaseHas('stock_adjustments', ['source' => 'opname', 'qty' => -3, 'status' => 'approved']);
        $this->assertFalse(W::isFrozen());
        $this->assertDatabaseHas('e_journals', ['journal_no' => DB::table('stock_adjustments')->value('number')]);
    }

    public function test_11_opname_rejected_recount(): void
    {
        $this->stock(50, 'A', 200);
        $this->wh()->post('/warehouse/opname/mulai');
        $op = DB::table('warehouse_opnames')->first();
        $this->wh()->post("/warehouse/opname/{$op->id}/hitung", ['actual' => [0 => 40], 'finish' => 1]);
        $this->actingAs($this->u('finance'))->post("/warehouse/opname/{$op->id}/putuskan", ['decision' => 'reject', 'reason' => 'Hitung ulang'])->assertSessionHasNoErrors();
        $this->assertSame(50.0, StockService::balance(null, $this->item->id));
        $this->assertSame('counting', DB::table('warehouse_opnames')->value('status'));
        $this->assertTrue(W::isFrozen());
    }

    public function test_12_no_direct_stock_edit_and_adjustment_needs_finance(): void
    {
        $this->wh()->get('/e/stock_movements/create')->assertNotFound();
        $this->wh()->put('/e/stock_movements/1', ['qty' => 5])->assertNotFound();
        $this->stock(10, 'A', 200);
        $this->wh()->post('/warehouse/penyesuaian', ['item_id' => $this->item->id, 'batch_no' => 'A', 'qty' => -2, 'reason' => 'pecah'])->assertSessionHasNoErrors();
        $a = DB::table('stock_adjustments')->first();
        $this->assertSame(10.0, StockService::balance(null, $this->item->id));
        $this->wh()->post("/warehouse/penyesuaian/{$a->id}/putuskan", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->u('finance'))->post("/warehouse/penyesuaian/{$a->id}/putuskan", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(8.0, StockService::balance(null, $this->item->id));
    }

    public function test_13_disposal_requires_ba(): void
    {
        StockService::receive(null, $this->item->id, 5, 'EXP', now()->subDays(3)->toDateString(), 'receipt_supplier');
        $this->wh()->post('/warehouse/pemusnahan', ['item_id' => $this->item->id, 'batch_no' => 'EXP', 'qty' => 5, 'reason' => 'kedaluwarsa'])->assertSessionHasNoErrors();
        $d = DB::table('disposals')->first();
        $this->wh()->post("/warehouse/pemusnahan/{$d->id}/putuskan", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->u('owner'))->post("/warehouse/pemusnahan/{$d->id}/putuskan", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->wh()->post("/warehouse/pemusnahan/{$d->id}/selesai")->assertSessionHasErrors(['ba_file' => W::BA_REQUIRED]);
        $this->assertSame(5.0, StockService::balance(null, $this->item->id));
        $this->wh()->post("/warehouse/pemusnahan/{$d->id}/selesai", ['ba_file' => UploadedFile::fake()->create('ba.pdf', 10), 'ba_date' => today()->toDateString(), 'witnesses' => 'A, B', 'method' => 'Dibakar'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, StockService::balance(null, $this->item->id));
        $this->assertDatabaseHas('stock_movements', ['type' => 'disposal', 'batch_no' => 'EXP']);
    }

    public function test_15_other_roles_forbidden_and_logged(): void
    {
        foreach (['marketing', 'hr'] as $role) {
            $this->actingAs($this->u($role))->get('/warehouse')->assertForbidden();
        }
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'forbidden')->count());
        $this->actingAs($this->u('it'))->get('/warehouse')->assertOk();
        $this->actingAs($this->u('it'))->post('/warehouse/opname/mulai')->assertForbidden();
    }

    public function test_home_cards_and_pages_render(): void
    {
        $this->stock(10, 'A', 20);
        $this->wh()->get('/warehouse')->assertOk()->assertSee('Stok Gabungan')->assertSee('Pemusnahan');
        foreach (['stok', 'stok-gabungan', 'penerimaan', 'permintaan', 'distribusi', 'transfer', 'retur', 'opname', 'pemusnahan', 'penyesuaian'] as $p) {
            $this->wh()->get("/warehouse/$p")->assertOk()->assertSee('Kembali ke Gudang Pusat');
        }
        $this->actingAs($this->u('warehouse'))->get('/dashboard')->assertOk()->assertSee('Kiriman &gt; 3 hari', false);
        $this->actingAs($this->u('finance'))->get('/finance')->assertOk()->assertSee('Penyesuaian &amp; opname gudang', false);
    }
}
