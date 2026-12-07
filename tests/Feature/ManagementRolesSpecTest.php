<?php

namespace Tests\Feature;

use App\Core\Security\Totp;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\Tariff;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spec Role Manajemen, skenario uji 1–10. */
class ManagementRolesSpecTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        config(['erp.mode' => 'cloud']);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function outlet(string $code): Outlet
    {
        return Outlet::create(['code' => $code, 'name' => "Klinik $code", 'classification' => 'pratama', 'services' => ['rawat_jalan'], 'status' => 'active']);
    }

    public function test_1_each_role_sees_only_its_own_menu(): void
    {
        $expect = [
            'purchasing' => ['Dashboard Purchasing', 'Pembelian & Pemasok'],
            'warehouse' => ['Dashboard Gudang Pusat', 'Gudang Pusat'],
            'ga' => ['Dashboard General Affairs', 'Umum & Aset'],
            'operations' => ['Dashboard Operasional', 'Organisasi & Outlet', 'Tarif', 'Laporan & BI'],
            'hr' => ['Dashboard SDM', 'SDM & Penggajian', 'Pengguna', 'Audit Trail'],
        ];
        foreach ($expect as $role => $labels) {
            $this->actingAs($this->user($role));
            $menu = array_column(app(\App\Core\Outlet\MenuBuilder::class)->build($this->user($role)), 'label');
            $this->assertSame([...$labels, 'Data Saya'], $menu, $role); // Spec HR §6: Data Saya untuk semua role
            $this->get('/dashboard')->assertOk()->assertSee($labels[0])->assertSee('data-role-dashboard', false)->assertDontSee('Keuangan & Akuntansi');
        }
    }

    public function test_2_url_outside_role_is_403_and_audited(): void
    {
        $ga = $this->user('ga');
        $this->actingAs($ga)->get('/m/Procurement')->assertForbidden()->assertSee('Anda tidak memiliki akses ke halaman ini.');
        $this->actingAs($ga)->get('/finance')->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $ga->id, 'action' => 'forbidden', 'entity' => 'access', 'entity_id' => 'm/Procurement']);
    }

    public function test_3_po_over_limit_waits_for_approval(): void
    {
        config(['erp.procurement.po_approval_limit' => 10000000]);
        $p = $this->user('purchasing');
        $sup = Entity::for('suppliers')->newQuery()->create(['name' => 'PT Farma', 'is_active' => true]);
        $this->actingAs($p)->post('/e/purchase_orders', ['po_no' => 'PO-9', 'supplier_id' => $sup->id, 'order_date' => '2026-12-07', 'status' => 'ordered', 'total' => 15000000])
            ->assertSessionHas('status', 'PO di atas Rp10.000.000 menunggu persetujuan Owner sebelum dikirim ke pemasok.');
        $po = DB::table('e_purchase_orders')->where('po_no', 'PO-9')->first();
        $this->assertSame('pending_approval', $po->status);
        // Mencoba langsung "Dipesan" tetap tertahan.
        $this->actingAs($p)->put("/e/purchase_orders/{$po->id}", ['po_no' => 'PO-9', 'supplier_id' => $sup->id, 'order_date' => '2026-12-07', 'status' => 'ordered', 'total' => 15000000]);
        $this->assertSame('pending_approval', DB::table('e_purchase_orders')->where('id', $po->id)->value('status'));
        $this->actingAs($this->user('warehouse'))->post("/warehouse/po/{$po->id}/receive", ['lines' => []])->assertStatus(409);
        $a = DB::table('finance_approvals')->where('type', 'po')->first();
        $this->actingAs($this->user('owner'))->post(route('finance.approvals.decide', $a->id), ['decision' => 'approve']);
        $this->assertSame('ordered', DB::table('e_purchase_orders')->where('id', $po->id)->value('status'));
        // Di bawah batas langsung Dipesan.
        $this->actingAs($p)->post('/e/purchase_orders', ['po_no' => 'PO-10', 'supplier_id' => $sup->id, 'order_date' => '2026-12-07', 'status' => 'ordered', 'total' => 5000000]);
        $this->assertSame('ordered', DB::table('e_purchase_orders')->where('po_no', 'PO-10')->value('status'));
    }

    public function test_4_cannot_approve_own_tariff_change(): void
    {
        $ops = $this->user('operations');
        $tariff = Tariff::firstOrFail();
        $this->actingAs($ops)->put(route('billing.tariffs.update', $tariff), ['price' => 99000, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertNotEquals(99000.0, (float) $tariff->fresh()->price);
        $change = DB::table('tariff_changes')->first();
        $this->actingAs($ops)->post(route('billing.tariffs.decide', $change->id), ['decision' => 'approve'])->assertForbidden();
        // Owner mengajukan dan menyetujui sendiri juga ditolak (C06).
        $owner = $this->user('owner');
        $this->actingAs($owner)->put(route('billing.tariffs.update', $tariff), ['price' => 88000, 'is_active' => 1]);
        $own = DB::table('tariff_changes')->where('requested_by', $owner->id)->first();
        $this->actingAs($owner)->post(route('billing.tariffs.decide', $own->id), ['decision' => 'approve'])->assertSessionHasErrors(['decision' => 'Anda tidak dapat menyetujui pengajuan Anda sendiri.']);
        $fin = $this->user('finance');
        $this->actingAs($fin)->put(route('billing.tariffs.update', $tariff), ['price' => 1, 'is_active' => 1])->assertForbidden(); // Finance tidak mengubah
        $this->actingAs($fin)->post(route('billing.tariffs.decide', $change->id), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame(99000.0, (float) $tariff->fresh()->price);
    }

    public function test_5_hr_creates_it_account_it_activates(): void
    {
        $hr = $this->user('hr');
        $it = $this->user('it');
        $this->actingAs($hr)->post('/users', ['name' => 'Budi IT', 'email' => 'budi.it@demo.test', 'password' => 'rahasia123', 'role' => 'it'])->assertSessionHasNoErrors();
        $budi = User::where('email', 'budi.it@demo.test')->firstOrFail();
        $this->assertTrue($budi->pending_activation);
        $this->assertFalse($budi->is_active);
        $this->post('/logout');
        $this->post('/login', ['email' => 'budi.it@demo.test', 'password' => 'rahasia123'])->assertSessionHasErrors(['email' => 'Akun Anda belum diaktifkan. Hubungi IT atau Admin Outlet.']);
        $this->actingAs($hr)->post(route('users.activate', $budi))->assertForbidden(); // HR tidak bisa mengaktifkan
        $this->actingAs($it)->post('/users', ['name' => 'X', 'email' => 'x@demo.test', 'password' => 'rahasia123', 'role' => 'ga'])->assertSessionHasNoErrors(); // IT = admin, boleh membuat
        $this->actingAs($it)->post(route('users.activate', $budi))->assertSessionHasNoErrors();
        $this->assertTrue($budi->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'users', 'entity_id' => (string) $budi->id, 'action' => 'created', 'user_id' => $hr->id]);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'users', 'entity_id' => (string) $budi->id, 'action' => 'activated', 'user_id' => $it->id]);
        $this->post('/logout');
        $this->post('/login', ['email' => 'budi.it@demo.test', 'password' => 'rahasia123'])->assertRedirect(route('dashboard'));
    }

    public function test_6_outlet_admin_of_other_outlet_cannot_activate(): void
    {
        [$a, $b] = [$this->outlet('KA'), $this->outlet('KB')];
        $adminB = User::create(['name' => 'Admin B', 'email' => 'adminb@demo.test', 'password' => 'password', 'role' => 'outlet_admin', 'account_type' => 'OUTLET', 'outlet_id' => $b->id]);
        $adminA = User::create(['name' => 'Admin A', 'email' => 'admina@demo.test', 'password' => 'password', 'role' => 'outlet_admin', 'account_type' => 'OUTLET', 'outlet_id' => $a->id]);
        $this->actingAs($this->user('hr'))->post('/users', ['name' => 'Perawat A', 'email' => 'perawat.a@demo.test', 'password' => 'rahasia123', 'role' => 'nurse', 'outlet_id' => $a->id])->assertSessionHasNoErrors();
        $nurse = User::where('email', 'perawat.a@demo.test')->firstOrFail();
        $this->assertSame('OUTLET', $nurse->account_type);
        $this->actingAs($adminB)->post(route('users.activate', $nurse))->assertForbidden();
        $this->actingAs($adminA)->post(route('users.activate', $nurse))->assertSessionHasNoErrors();
        $this->assertTrue($nurse->fresh()->is_active);
    }

    public function test_6b_it_can_activate_outlet_staff(): void
    {
        $a = $this->outlet('KA');
        $this->actingAs($this->user('hr'))->post('/users', ['name' => 'Perawat A', 'email' => 'perawat.a@demo.test', 'password' => 'rahasia123', 'role' => 'nurse', 'outlet_id' => $a->id])->assertSessionHasNoErrors();
        $nurse = User::where('email', 'perawat.a@demo.test')->firstOrFail();
        $this->actingAs($this->user('it'))->post(route('users.activate', $nurse))->assertSessionHasNoErrors();
        $this->assertTrue($nurse->fresh()->is_active);
    }

    public function test_7_one_role_only(): void
    {
        $hr = $this->user('hr');
        $target = $this->user('ga');
        $this->actingAs($hr)->put("/users/{$target->id}", ['role' => ['ga', 'it']])->assertSessionHasErrors(['role' => 'Satu user hanya boleh memiliki satu role.']);
        $this->actingAs($hr)->post('/users', ['name' => 'Y', 'email' => 'y@demo.test', 'password' => 'rahasia123', 'role' => ['ga', 'it']])->assertSessionHasErrors(['role' => 'Satu user hanya boleh memiliki satu role.']);
        // Ganti role menunggu aktivasi IT.
        $this->actingAs($hr)->put("/users/{$target->id}", ['role' => 'purchasing'])->assertSessionHasNoErrors();
        $this->assertSame(['ga', 'purchasing'], [$target->fresh()->role, $target->fresh()->pending_role]);
        $this->actingAs($this->user('it'))->post(route('users.activate', $target));
        $this->assertSame('purchasing', $target->fresh()->role);
        $this->actingAs($hr)->post('/users', ['name' => 'Z', 'email' => 'z@demo.test', 'password' => 'rahasia123', 'role' => 'owner'])->assertSessionHasErrors('role');
    }

    public function test_8_operations_cannot_open_patient_record(): void
    {
        $ops = $this->user('operations');
        $this->actingAs($ops)->get('/emr/records')->assertForbidden();
        $this->actingAs($ops)->get('/patients')->assertForbidden();
        $this->assertGreaterThanOrEqual(1, DB::table('audit_logs')->where('user_id', $ops->id)->where('action', 'forbidden')->count());
    }

    public function test_9_finance_without_2fa_must_setup_and_wrong_code_fails(): void
    {
        config(['erp.management_2fa' => true]);
        $fin = $this->user('finance');
        $this->actingAs($fin)->get('/finance')->assertRedirect(route('2fa.setup'));
        $this->actingAs($fin)->get(route('2fa.setup'))->assertOk();
        $secret = Totp::generateSecret();
        $fin->forceFill(['two_factor_secret' => $secret, 'two_factor_enabled' => true])->save();
        $this->post('/logout');
        $this->post('/login', ['email' => $fin->email, 'password' => 'password'])->assertRedirect(route('2fa.challenge'));
        $this->post('/2fa/challenge', ['code' => '000000'])->assertSessionHasErrors(['code' => 'Kode verifikasi salah atau kedaluwarsa.']);
        $this->assertGuest();
    }

    public function test_10_admin_migrated_to_it(): void
    {
        $id = DB::table('users')->insertGetId(['name' => 'Admin Lama', 'email' => 'lama@demo.test', 'password' => bcrypt('x'), 'role' => 'admin', 'account_type' => 'MANAJEMEN',
            'sync_uuid' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        (require database_path('migrations/2026_12_14_000001_management_roles.php'))->up();
        $this->assertSame('it', DB::table('users')->where('id', $id)->value('role'));
        $this->assertArrayNotHasKey('admin', config('rbac.roles'));
    }
}
