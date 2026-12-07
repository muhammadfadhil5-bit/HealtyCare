<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\User;
use Tests\LocalTestCase;

class AttendanceRolesTest extends LocalTestCase
{
    private const POS = ['latitude' => -6.2001, 'longitude' => 106.8167];

    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet->update(['latitude' => -6.2000000, 'longitude' => 106.8166660, 'geofence_m' => 100]);
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->first() ?? User::factory()->create(['role' => $role, 'email' => "$role@att.test", 'name' => ucfirst($role).' Tes']);
    }

    public static function staffRoles(): array
    {
        return array_map(fn ($r) => [$r], [...config_roles(), 'outlet_admin']);
    }

    /** @dataProvider staffRoles */
    public function test_role_can_check_in_out_and_see_history(string $role): void
    {
        $u = $this->user($role);
        $this->assertContains('Attendance', array_column(app(\App\Core\Outlet\MenuBuilder::class)->build($u), 'module'));   // menu Absensi tampil
        $this->actingAs($u)->post('/attendance/check-in', self::POS)->assertRedirect();
        $this->actingAs($u)->post('/attendance/check-out', self::POS)->assertRedirect();
        $log = Entity::for('attendance_logs')->newQuery()->where('user_id', (string) $u->id)->firstOrFail();
        $this->assertNotNull($log->check_in);
        $this->assertNotNull($log->check_out);
        $this->assertSame($this->outlet->id, $log->outlet_id);
        $this->actingAs($u)->get('/attendance')->assertOk()->assertSee('Riwayat saya')->assertSee($log->check_in);
        $this->actingAs($u)->post('/attendance/check-out', self::POS)->assertStatus(409);
    }

    /** @dataProvider staffRoles */
    public function test_geofence_rejects_far_location(string $role): void
    {
        $this->actingAs($this->user($role))->post('/attendance/check-in', ['latitude' => -6.3, 'longitude' => 106.9])->assertStatus(422);
        $this->assertSame(0, Entity::for('attendance_logs')->newQuery()->count());
    }

    public function test_recap_visible_to_admins_only(): void
    {
        $doctor = $this->user('doctor');
        $this->actingAs($doctor)->post('/attendance/check-in', self::POS);
        foreach (['owner', 'outlet_admin', 'hr'] as $r) {
            $this->actingAs($this->user($r))->get('/attendance/recap')->assertOk()->assertSee($doctor->name);
        }
        foreach (config_roles() as $r) {
            $this->actingAs($this->user($r))->get('/attendance/recap')->assertForbidden();
        }
    }
}

function config_roles(): array
{
    return ['doctor', 'nurse', 'ward_nurse', 'cashier', 'registration', 'pharmacist', 'lab_analyst', 'radiographer'];
}
