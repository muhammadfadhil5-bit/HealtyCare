<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountAccessAuditSpecTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
    }

    private function outlet(): Outlet
    {
        return Outlet::create(['code' => 'OT-'.strtoupper(fake()->unique()->lexify('???')), 'name' => 'Outlet Uji', 'classification' => 'pratama', 'services' => ['rawat_jalan'], 'status' => 'active']);
    }

    private function user(string $email, string $role, ?string $outletId = null, array $extra = []): User
    {
        return User::create(['name' => $role, 'email' => $email, 'password' => Hash::make('secret-password'), 'role' => $role, 'outlet_id' => $outletId] + $extra);
    }

    private function localLogin(User $user, string $password = 'secret-password'): \Illuminate\Testing\TestResponse
    {
        putenv('ERP_MODE=local'); config(['erp.mode' => 'local']);
        return $this->post('/login', ['email' => $user->email, 'password' => $password]);
    }

    private function cloudLogin(User $user, string $password = 'secret-password'): \Illuminate\Testing\TestResponse
    {
        putenv('ERP_MODE=cloud'); config(['erp.mode' => 'cloud']);
        return $this->post('/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_p01_outlet_account_can_login_locally(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id);
        $this->localLogin($user)->assertRedirect(); $this->assertAuthenticatedAs($user);
    }

    public function test_p02_outlet_account_cannot_login_to_cloud(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id);
        $this->cloudLogin($user)->assertSessionHasErrors('email')->assertSessionHasErrors(['email' => 'Email atau password salah.']);
        $this->assertGuest();
    }

    public function test_p03_management_account_can_login_to_cloud(): void
    {
        $user = $this->user('hr@spec.test', 'hr');
        $this->cloudLogin($user)->assertRedirect(); $this->assertAuthenticatedAs($user);
    }

    public function test_p04_management_account_cannot_login_locally(): void
    {
        $user = $this->user('hr@spec.test', 'hr');
        $this->localLogin($user)->assertSessionHasErrors(['email' => 'Email atau password salah.']); $this->assertGuest();
    }

    public function test_p05_wrong_platform_login_is_audited_with_actual_reason(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id);
        $this->cloudLogin($user);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'login', 'entity_id' => (string) $user->id, 'action' => 'platform_mismatch']);
    }

    public function test_p06_unknown_bad_password_and_wrong_platform_use_same_message(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id);
        $this->localLogin($user, 'wrong-pass')->assertSessionHasErrors(['email' => 'Email atau password salah.']);
        $this->post('/login', ['email' => 'missing@spec.test', 'password' => 'wrong-pass'])->assertSessionHasErrors(['email' => 'Email atau password salah.']);
        $this->cloudLogin($user)->assertSessionHasErrors(['email' => 'Email atau password salah.']);
    }

    public function test_p07_cloud_created_outlet_account_is_pulled_to_its_outlet(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'outlet_id' => $outlet->id, 'account_type' => 'OUTLET']);
        $this->assertContains('users', \App\Core\Sync\DownTables::all());
    }

    public function test_p08_cloud_deactivation_does_not_disable_local_copy_before_sync(): void
    {
        // Cloud dan server lokal memakai database terpisah; tes ini berjalan di satu database
        // sehingga "salinan lokal sebelum sync" tidak bisa dimodelkan di sini.
        $this->markTestIncomplete('Butuh dua database (cloud & lokal) untuk menguji jeda sinkronisasi penonaktifan.');
    }

    public function test_p09_synced_deactivation_blocks_local_login(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id, ['is_active' => false]);
        $this->localLogin($user)->assertSessionHasErrors('email'); $this->assertGuest();
    }

    public function test_p10_five_consecutive_local_login_failures_lock_the_account(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id);
        for ($i = 0; $i < 5; $i++) $this->localLogin($user, 'wrong-pass');
        $this->assertTrue($user->fresh()->is_locked);
        $this->localLogin($user)->assertSessionHasErrors('email');
    }

    public function test_p11_staff_password_reset_unlocks_account_and_sets_temporary_password(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id); $staff = $this->user('staff@spec.test', 'registration', $outlet->id, ['is_locked' => true]);
        $this->actingAs($admin)->post('/users/'.$staff->id.'/reset-password')->assertOk()->assertJsonStructure(['temporary_password']);
        $this->assertFalse($staff->fresh()->is_locked); $this->assertTrue($staff->fresh()->must_change_password);
    }

    public function test_p12_locked_account_stays_locked_without_reset(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id, ['is_locked' => true]);
        $this->localLogin($user)->assertSessionHasErrors('email'); $this->assertTrue($user->fresh()->is_locked);
    }

    public function test_p13_management_can_reset_locked_outlet_admin_in_cloud(): void
    {
        $outlet = $this->outlet(); $manager = $this->user('hr@spec.test', 'hr'); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id, ['is_locked' => true]);
        $this->actingAs($manager)->post('/users/'.$admin->id.'/reset-password')->assertOk();
        $this->assertFalse($admin->fresh()->is_locked);
    }

    public function test_p14_outlet_admin_remains_locked_offline_until_cloud_reset_syncs(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id, ['is_locked' => true]);
        $this->localLogin($admin)->assertSessionHasErrors('email'); $this->assertTrue($admin->fresh()->is_locked);
    }

    public function test_p15_second_outlet_admin_is_rejected(): void
    {
        $outlet = $this->outlet(); $this->user('admin@spec.test', 'outlet_admin', $outlet->id);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->user('admin2@spec.test', 'outlet_admin', $outlet->id);
    }

    public function test_p16_local_admin_password_reset_shows_temporary_password_once(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id); $staff = $this->user('staff@spec.test', 'registration', $outlet->id);
        $response = $this->actingAs($admin)->post('/users/'.$staff->id.'/reset-password')->assertOk()->assertJsonStructure(['temporary_password']);
        $this->assertNotSame('', $response->json('temporary_password'));
    }

    public function test_p17_temporary_password_is_not_kept_for_a_second_display(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id); $staff = $this->user('staff@spec.test', 'registration', $outlet->id);
        $this->actingAs($admin)->post('/users/'.$staff->id.'/reset-password')->assertOk();
        $this->get('/users/'.$staff->id.'/temporary-password')->assertNotFound();
    }

    public function test_p18_temporary_password_requires_password_change_before_app_access(): void
    {
        $outlet = $this->outlet(); $user = $this->user('staff@spec.test', 'registration', $outlet->id, ['must_change_password' => true]);
        $this->localLogin($user)->assertRedirect('/account/password/change');
        $this->get('/dashboard')->assertRedirect('/account/password/change');
    }

    public function test_p19_password_reset_audit_does_not_contain_password(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id); $staff = $this->user('staff@spec.test', 'registration', $outlet->id);
        $response = $this->actingAs($admin)->post('/users/'.$staff->id.'/reset-password')->assertOk();
        $audit = DB::table('audit_logs')->where('action', 'password_reset')->first();
        $this->assertNotNull($audit); $this->assertStringNotContainsString($response->json('temporary_password'), $audit->changes);
    }

    public function test_p20_local_password_hash_is_synced_to_cloud_outbox(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id); $staff = $this->user('staff@spec.test', 'registration', $outlet->id);
        config(['erp.mode' => 'local']);
        $this->actingAs($admin)->post('/users/'.$staff->id.'/reset-password')->assertOk();
        $record = DB::table('sync_outbox')->where('entity', 'users')->where('entity_id', $staff->id)->latest('id')->first();
        $this->assertNotNull($record); $payload = json_decode($record->payload, true); $this->assertNotSame('', $payload['password']); $this->assertStringStartsWith('$2', $payload['password']);
    }

    public function test_p21_password_change_with_newer_cloud_timestamp_wins(): void
    {
        $this->markTestIncomplete('Password conflict resolution must compare password_changed_at across sync.');
    }

    public function test_p22_password_change_with_newer_local_timestamp_wins(): void
    {
        $this->markTestIncomplete('Password conflict resolution must compare password_changed_at across sync.');
    }

    public function test_p23_local_admin_cannot_reset_own_password_or_another_outlets_password(): void
    {
        $outlet = $this->outlet(); $other = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id); $outsideStaff = $this->user('elsewhere@spec.test', 'registration', $other->id);
        $this->actingAs($admin)->post('/users/'.$admin->id.'/reset-password')->assertForbidden();
        $this->post('/users/'.$outsideStaff->id.'/reset-password')->assertNotFound();
    }

    public function test_p54_outlet_admin_only_sees_own_outlet_audit_records(): void
    {
        $outlet = $this->outlet(); $other = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id);
        DB::table('audit_logs')->insert([['user_id' => $admin->id, 'entity' => 'visits', 'entity_id' => 'own', 'action' => 'updated', 'changes' => '{}', 'outlet_id' => $outlet->id, 'created_at' => now()], ['user_id' => $admin->id, 'entity' => 'visits', 'entity_id' => 'other', 'action' => 'updated', 'changes' => '{}', 'outlet_id' => $other->id, 'created_at' => now()]]);
        $this->actingAs($admin)->get('/audit')->assertOk()->assertSee('own')->assertDontSee('other');
    }

    public function test_p55_outlet_admin_can_filter_audit_and_see_nonmedical_changes_and_reason(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id);
        DB::table('audit_logs')->insert(['user_id' => $admin->id, 'entity' => 'visits', 'entity_id' => 'v-1', 'action' => 'updated', 'changes' => json_encode(['reason' => 'Koreksi data', 'old' => 'A', 'new' => 'B']), 'outlet_id' => $outlet->id, 'created_at' => now()]);
        $this->actingAs($admin)->get('/audit?entity=visits')->assertOk()->assertSee('Koreksi data')->assertSee('A')->assertSee('B');
    }

    public function test_p56_audit_records_have_no_edit_or_delete_routes(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('audit.update'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('audit.delete'));
    }

    public function test_p57_outlet_admin_cannot_read_other_outlet_audit(): void
    {
        $outlet = $this->outlet(); $other = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id);
        DB::table('audit_logs')->insert(['user_id' => $admin->id, 'entity' => 'visits', 'entity_id' => 'secret-other-outlet', 'action' => 'updated', 'changes' => '{}', 'outlet_id' => $other->id, 'created_at' => now()]);
        $this->actingAs($admin)->get('/audit')->assertDontSee('secret-other-outlet');
    }

    public function test_p58_management_audit_can_see_records_across_outlets(): void
    {
        $outlet = $this->outlet(); $other = $this->outlet(); $manager = $this->user('hr@spec.test', 'hr');
        DB::table('audit_logs')->insert(['user_id' => $manager->id, 'entity' => 'outlets', 'entity_id' => $other->id, 'action' => 'updated', 'changes' => '{}', 'outlet_id' => $other->id, 'created_at' => now()]);
        $this->actingAs($manager)->get('/audit')->assertOk()->assertSee($other->id);
    }

    public function test_p59_outlet_admin_sees_medical_audit_metadata_without_old_or_new_values(): void
    {
        $outlet = $this->outlet(); $admin = $this->user('admin@spec.test', 'outlet_admin', $outlet->id);
        DB::table('audit_logs')->insert(['user_id' => $admin->id, 'entity' => 'consultations', 'entity_id' => 'c1', 'action' => 'corrected', 'changes' => json_encode(['category' => 'medical', 'patient' => 'Patient Name', 'visit' => 'Visit 123', 'kind' => 'diagnosis', 'reason' => 'Koreksi', 'status' => 'corrected', 'old' => 'Sensitive Old', 'new' => 'Sensitive New']), 'outlet_id' => $outlet->id, 'created_at' => now()]);
        $this->actingAs($admin)->get('/audit')->assertSee('Patient Name')->assertSee('diagnosis')->assertSee('Koreksi')->assertDontSee('Sensitive Old')->assertDontSee('Sensitive New');
    }

    public function test_p60_authorized_clinician_can_see_medical_audit_values(): void
    {
        $outlet = $this->outlet(); $doctor = $this->user('doctor@spec.test', 'doctor', $outlet->id);
        DB::table('audit_logs')->insert(['user_id' => $doctor->id, 'entity' => 'consultations', 'entity_id' => 'c1', 'action' => 'corrected', 'changes' => json_encode(['category' => 'medical', 'old' => 'Old diagnosis', 'new' => 'New diagnosis']), 'outlet_id' => $outlet->id, 'created_at' => now()]);
        $this->actingAs($doctor)->get('/audit')->assertOk()->assertSee('Old diagnosis')->assertSee('New diagnosis');
    }

    public function test_demo_dropdown_follows_server_mode(): void
    {
        $this->app['env'] = 'local';
        config(['erp.mode' => 'cloud']);
        $this->get('/login')->assertOk()->assertSee('owner@demo.test')->assertDontSee('kasir@demo.test');
        config(['erp.mode' => 'local']);
        $this->get('/login')->assertOk()->assertSee('kasir@demo.test')->assertDontSee('owner@demo.test');
    }

    public function test_mode_switch_changes_only_erp_mode_line_and_logs_out(): void
    {
        $this->app['env'] = 'local';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $dir = sys_get_temp_dir().'/hc-env-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/.env", "APP_NAME=Tes\nDB_CONNECTION=mysql\nERP_MODE=cloud  \nERP_CLOUD_URL=\n");
        $this->app->useEnvironmentPath($dir);
        config(['erp.mode' => 'cloud']);
        $owner = User::where('email', 'owner@demo.test')->firstOrFail();
        $this->actingAs($owner)->post('/dev/mode', ['mode' => 'local'])->assertRedirect('/login');
        $this->assertSame("APP_NAME=Tes\nDB_CONNECTION=mysql\nERP_MODE=local\nERP_CLOUD_URL=\n", file_get_contents("$dir/.env"));
        $this->assertStringContainsString('ERP_MODE=cloud', file_get_contents("$dir/.env.bak"));
        $this->assertGuest();
        $this->post('/dev/mode', ['mode' => 'staging'])->assertStatus(422);
        $this->app['env'] = 'production';
        $this->post('/dev/mode', ['mode' => 'cloud'])->assertNotFound();
        array_map('unlink', glob("$dir/.env*")); rmdir($dir);
    }

    public function test_session_of_wrong_account_type_is_logged_out(): void
    {
        config(['erp.mode' => 'local']);
        $kasir = User::where('email', 'kasir@demo.test')->firstOrFail();
        $this->post('/login', ['email' => $kasir->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticated();
        $this->get('/dashboard')->assertOk();
        config(['erp.mode' => 'cloud']);
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }
}
