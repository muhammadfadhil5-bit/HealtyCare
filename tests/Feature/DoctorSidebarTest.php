<?php

namespace Tests\Feature;

use App\Core\Outlet\DoctorMenuPolicy;
use App\Core\Outlet\ModuleResolver;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\LocalTestCase;

/** Aturan sidebar dokter: menu poli khusus = jadwal praktik hari ini (C30) + layanan poli aktif di outlet. */
class DoctorSidebarTest extends LocalTestCase
{
    private function doctor(string $name): User
    {
        $u = User::where('role', 'doctor')->firstOrFail()->replicate();
        $u->fill(['name' => $name, 'email' => str($name)->slug().'@test.local', 'sync_uuid' => (string) str()->uuid()])->save();

        return $u;
    }

    private function modules(array $mods): void
    {
        config(['erp.modules.local_override' => $mods]);
        app(ModuleResolver::class)->flush();
        app(DoctorMenuPolicy::class)->flush();
    }

    private function menu(User $u): array
    {
        $this->actingAs($u);
        app(DoctorMenuPolicy::class)->flush();

        return array_column(app(\App\Core\Outlet\MenuBuilder::class)->build($u), 'label');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->modules(['Registration', 'Emr', 'Billing', 'Dental', 'Kia']);
    }

    public function test_general_doctor_does_not_see_dental_and_url_is_denied_and_logged(): void
    {
        $andi = $this->doctor('dr. Andi Umum');
        $this->scheduleDoctor($andi, 'umum');
        $menu = $this->menu($andi);
        $this->assertContains('Antrian Saya', $menu);
        $this->assertContains('Pemeriksaan', $menu);
        $this->assertNotContains('Poli Gigi', $menu);
        $this->assertNotContains('KIA', $menu);

        $this->actingAs($andi)->get('/dental')->assertForbidden();
        $this->actingAs($andi)->get('/m/Kia')->assertForbidden();
        $this->assertTrue(DB::table('audit_logs')->where('action', 'menu_access_denied')->where('user_id', $andi->id)->where('entity_id', 'Dental')->exists());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'menu_access_denied')->where('user_id', $andi->id)->where('entity_id', 'Kia')->exists());
    }

    public function test_dentist_sees_dental_menu_and_can_open_it(): void
    {
        $siti = $this->doctor('drg. Siti Gigi');
        $this->scheduleDoctor($siti, 'gigi');
        $menu = $this->menu($siti);
        $this->assertContains('Poli Gigi', $menu);
        $this->assertContains('Antrian Saya', $menu);
        $this->actingAs($siti)->get('/dental')->assertOk();
    }

    public function test_kia_menu_follows_todays_schedule_only(): void
    {
        // Jadwal dicek per hari: Poli Umum hari Senin, KIA hari Rabu.
        $rina = $this->doctor('dr. Rina Dua Poli');
        $this->scheduleDoctor($rina, 'umum', 1);
        $this->scheduleDoctor($rina, 'kia', 3);

        Carbon::setTestNow(Carbon::parse('2026-12-07 15:00')); // Senin
        $this->assertNotContains('KIA', $this->menu($rina));
        $this->actingAs($rina)->get('/m/Kia')->assertForbidden();

        Carbon::setTestNow(Carbon::parse('2026-12-09 08:00')); // Rabu
        $this->assertContains('KIA', $this->menu($rina));
        $this->actingAs($rina)->get('/m/Kia')->assertOk();
        Carbon::setTestNow();
    }

    public function test_outlet_without_dental_service_hides_menu_for_everyone(): void
    {
        $this->modules(['Registration', 'Emr', 'Billing', 'Kia']);
        $siti = $this->doctor('drg. Siti Tanpa Layanan');
        $this->scheduleDoctor($siti, 'gigi');
        $this->assertNotContains('Poli Gigi', $this->menu($siti));
        foreach (['outlet_admin', 'nurse'] as $role) {
            if ($u = User::where('role', $role)->first()) {
                $this->assertNotContains('Poli Gigi', $this->menu($u));
            }
        }
    }
}
