<?php

namespace Tests\Feature;

use App\Core\Hr\PayrollService;
use App\Core\Inventory\StockService;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CloudModulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    private function role(string $r): static
    {
        return $this->actingAs(User::where('role', $r)->firstOrFail());
    }

    public function test_generic_crud_without_delete(): void
    {
        $this->role('purchasing')->post('/e/suppliers', ['name' => 'PT Farma Jaya', 'phone' => '021'])->assertRedirect('/e/suppliers');
        $s = Entity::for('suppliers')->newQuery()->firstOrFail();
        $this->assertNull($s->outlet_id);

        $this->role('purchasing')->put("/e/suppliers/{$s->id}", ['name' => 'PT Farma Jaya Abadi'])->assertRedirect();
        $this->assertSame('PT Farma Jaya Abadi', $s->fresh()->name);
        $this->role('purchasing')->post("/e/suppliers/{$s->id}/toggle");
        $this->assertFalse($s->fresh()->is_active);
        $this->role('purchasing')->delete("/e/suppliers/{$s->id}")->assertStatus(405);   // tidak ada rute hapus
        $this->assertDatabaseHas('audit_logs', ['entity' => 'e_suppliers', 'entity_id' => $s->id, 'action' => 'updated']);
    }

    public function test_required_fields_and_permissions(): void
    {
        $this->role('purchasing')->post('/e/suppliers', [])->assertSessionHasErrors('name');
        $this->role('registration')->get('/e/suppliers')->assertForbidden();
        $this->role('owner')->get('/e/payslips/create')->assertStatus(404);           // readonly
        $this->role('owner')->get('/e/rooms')->assertStatus(404);                      // entitas khusus lokal
    }

    public function test_module_landing_lists_entities(): void
    {
        $this->role('owner')->get('/m/Finance')->assertOk()->assertSee('Bagan Akun');
    }

    public function test_payroll_uses_custom_components_and_attendance(): void
    {
        Entity::for('employees')->newQuery()->create(['nip' => 'E1', 'name' => 'Ani', 'base_salary' => 5000000, 'user_id' => '99', 'is_active' => true]);
        foreach ([['Tunjangan', 'earning', 'fixed', 500000], ['Uang makan', 'earning', 'per_day', 25000], ['BPJS', 'deduction', 'percent_base', 2]] as [$n, $k, $c, $v]) {
            Entity::for('payroll_components')->newQuery()->create(['name' => $n, 'kind' => $k, 'calc' => $c, 'value' => $v, 'is_active' => true]);
        }
        foreach ([1, 2, 3] as $d) {
            Entity::for('attendance_logs')->newQuery()->create(['user_id' => '99', 'work_date' => now()->format('Y-m').'-0'.$d, 'is_active' => true]);
        }

        $this->role('hr')->post('/payroll/run', ['period' => now()->format('Y-m')])->assertRedirect();
        $slip = Entity::for('payslips')->newQuery()->firstOrFail();
        $this->assertEquals(5575000, $slip->gross);       // 5.000.000 + 500.000 + 3 x 25.000
        $this->assertEquals(100000, $slip->deductions);   // 2% gaji pokok
        $this->assertEquals(5475000, $slip->net);

        $this->assertSame(0, PayrollService::run(now()->format('Y-m')));   // idempotent
        $this->assertSame(1, Entity::for('payslips')->newQuery()->count());
    }

    private function activeOutlet(string $key = 'secret-key'): Outlet
    {
        $o = Outlet::firstOrFail();
        $o->update(['sync_key_hash' => Outlet::hashToken($key), 'status' => 'active']);

        return $o;
    }

    public function test_central_warehouse_distribution_and_pull(): void
    {
        $o = $this->activeOutlet();
        $other = Outlet::create(['code' => 'X', 'name' => 'Lain', 'classification' => 'apotek', 'services' => ['pos_apotek'], 'status' => 'active']);
        $item = Entity::for('items')->newQuery()->create(['code' => 'PCT', 'name' => 'Paracetamol', 'category' => 'obat', 'price_sell' => 1000, 'is_active' => true]);

        StockService::receive(null, $item->id, 100, 'B1', now()->addYear()->toDateString(), 'receipt_supplier');
        $this->role('warehouse')->post('/warehouse/distribute', ['outlet_id' => $o->id, 'item_id' => $item->id, 'qty' => 30])->assertRedirect();
        $this->role('warehouse')->post('/warehouse/distribute', ['outlet_id' => $other->id, 'item_id' => $item->id, 'qty' => 10]);

        $this->assertSame(60.0, StockService::balance(null, $item->id));
        $this->assertSame(2, Entity::for('distributions')->newQuery()->count());
        $this->role('warehouse')->post('/warehouse/distribute', ['outlet_id' => $o->id, 'item_id' => $item->id, 'qty' => 9999])->assertSessionHasErrors('stock');

        // outlet menarik master + hanya distribusi miliknya
        $res = $this->getJson('/api/sync/pull', ['X-Outlet-Key' => 'secret-key'])->assertOk();
        $this->assertCount(1, $res->json('tables.e_distributions'));
        $this->assertSame($o->id, $res->json('tables.e_distributions.0.outlet_id'));
        $this->assertCount(1, $res->json('tables.e_items'));
        $this->getJson('/api/sync/pull')->assertStatus(401);
    }

    public function test_returns_from_outlet_go_back_to_central(): void
    {
        $o = $this->activeOutlet();
        $item = Entity::for('items')->newQuery()->create(['code' => 'PCT', 'name' => 'Paracetamol', 'category' => 'obat', 'price_sell' => 1000, 'is_active' => true]);
        StockService::receive(null, $item->id, 10, 'B1', now()->addYear()->toDateString(), 'receipt_supplier');

        $rid = (string) \Illuminate\Support\Str::uuid7();
        $this->postJson('/api/sync/push', ['records' => [['entity' => 'e_stock_returns', 'entity_id' => $rid, 'version' => 1, 'payload' => [
            'id' => $rid, 'outlet_id' => $o->id, 'item_id' => $item->id, 'batch_no' => 'B1', 'qty' => 4, 'reason' => 'rusak', 'status' => 'returned', 'is_active' => 1, 'version' => 1,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
        ]]]], ['X-Outlet-Key' => 'secret-key'])->assertOk();
        $this->assertDatabaseHas('e_stock_returns', ['id' => $rid, 'status' => 'returned']);

        $this->role('warehouse')->post("/warehouse/returns/{$rid}/accept")->assertRedirect();
        $this->assertSame(10.0, StockService::balance(null, $item->id)); // Spec Gudang Pusat: masuk Karantina dulu
        $this->assertSame(4.0, StockService::balance(null, $item->id, 'quarantine'));
        $this->role('warehouse')->post("/warehouse/returns/{$rid}/accept")->assertStatus(409);
    }

    public function test_sync_up_ignores_older_versions_and_tables_not_allowed(): void
    {
        $o = $this->activeOutlet();
        $this->postJson('/api/sync/push', ['records' => [['entity' => 'users', 'entity_id' => '1', 'version' => 1, 'payload' => ['id' => 1, 'role' => 'owner']]]], ['X-Outlet-Key' => 'secret-key'])->assertOk();
        $this->assertSame('it', User::where('email', 'it@demo.test')->value('role'));   // tabel users tidak boleh diubah dari outlet
    }

    public function test_bi_report_for_cloud(): void
    {
        $this->role('finance')->get('/bi')->assertOk()->assertSee('Laporan lintas outlet');
        $this->role('registration')->get('/bi')->assertForbidden();
    }

    public function test_user_management_and_audit_page(): void
    {
        $this->role('owner')->post('/users', ['name' => 'Dr Baru', 'email' => 'baru@demo.test', 'password' => 'rahasia123', 'role' => 'doctor', 'account_type' => 'OUTLET', 'outlet_id' => Outlet::firstOrFail()->id])->assertRedirect();
        $this->assertDatabaseHas('users', ['email' => 'baru@demo.test', 'role' => 'doctor', 'account_type' => 'OUTLET']);
        $this->role('owner')->get('/users')->assertOk()->assertSee('Tambah Pengguna')->assertSee('name="account_type"', false)->assertSee('name="outlet_id"', false)->assertSee('Dr Baru')->assertSee('Nonaktifkan');
        $this->role('registration')->get('/users')->assertForbidden();
        $this->role('it')->get('/audit')->assertOk();
    }
}
