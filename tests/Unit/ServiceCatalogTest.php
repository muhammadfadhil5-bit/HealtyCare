<?php

namespace Tests\Unit;

use App\Core\Outlet\ModuleResolver;
use App\Core\Outlet\ServiceCatalog;
use App\Models\Outlet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_rawat_inap_requires_rawat_jalan(): void
    {
        $errors = ServiceCatalog::validate('pratama', ['rawat_inap']);
        $this->assertNotEmpty($errors);
        $this->assertSame([], ServiceCatalog::validate('pratama', ['rawat_jalan', 'rawat_inap']));
    }

    public function test_pharmacy_cannot_take_clinic_services(): void
    {
        $this->assertNotEmpty(ServiceCatalog::validate('apotek', ['rawat_jalan']));
        $this->assertSame([], ServiceCatalog::validate('apotek', ['pos_apotek', 'booking_online']));
    }

    public function test_empty_selection_is_invalid(): void
    {
        $this->assertNotEmpty(ServiceCatalog::validate('pratama', []));
    }

    public function test_presets_are_valid(): void
    {
        foreach (config('erp.presets') as $key => $p) {
            $this->assertSame([], ServiceCatalog::validate($p['classification'], $p['services']), "preset $key");
        }
    }

    public function test_local_modules_follow_outlet_services(): void
    {
        config(['erp.mode' => 'local']);
        Outlet::create(['code' => 'X1', 'name' => 'X', 'classification' => 'pratama', 'services' => ['rawat_jalan', 'laboratorium'], 'status' => 'active', 'activated_at' => now()]);

        $mods = (new ModuleResolver)->enabled();
        $this->assertContains('Emr', $mods);
        $this->assertContains('Laboratory', $mods);
        $this->assertNotContains('Inpatient', $mods);
        $this->assertNotContains('Organization', $mods);
    }

    public function test_cloud_modules_are_management_only(): void
    {
        config(['erp.mode' => 'cloud']);
        $mods = (new ModuleResolver)->enabled();
        $this->assertContains('Organization', $mods);
        $this->assertNotContains('Emr', $mods);
    }
}
