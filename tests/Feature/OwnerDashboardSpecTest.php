<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spec Dashboard Owner (C36), skenario DO01–DO12. */
class OwnerDashboardSpecTest extends TestCase
{
    use RefreshDatabase;

    private string $k1;
    private string $k2;
    private string $ap;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        config(['erp.mode' => 'cloud']);
        $this->travelTo(Carbon::parse('2026-12-07 17:00'));
        $mk = fn ($code, $name, $cls) => tap((string) Str::uuid(), fn ($id) => DB::table('outlets')->insert(['id' => $id, 'code' => $code, 'name' => $name, 'classification' => $cls,
            'services' => '[]', 'status' => 'active', 'last_seen_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()]));
        $this->k1 = $mk('K1', 'Klinik 1', 'pratama');
        $this->k2 = $mk('K2', 'Klinik 2', 'pratama');
        $this->ap = $mk('AP', 'Apotek', 'apotek');
    }

    private function patient(string $name = 'Pasien'): string
    {
        $id = (string) Str::uuid();
        DB::table('patients')->insert(['id' => $id, 'outlet_id' => $this->k1, 'mrn' => 'RM-'.(++$this->seq), 'name' => $name, 'birth_date' => '1990-01-01', 'sex' => 'L', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function visit(string $outlet, string $date, ?string $patient = null, string $payer = 'umum'): string
    {
        $id = (string) Str::uuid();
        DB::table('visits')->insert(['id' => $id, 'outlet_id' => $outlet, 'patient_id' => $patient ?? $this->patient(), 'visit_date' => $date, 'poli' => 'umum',
            'queue_no' => ++$this->seq, 'payer_type' => $payer, 'status' => 'done', 'created_at' => $date.' 09:00', 'updated_at' => $date.' 09:00']);

        return $id;
    }

    private function invoice(string $outlet, float $total, string $date, string $status = 'paid'): string
    {
        $id = (string) Str::uuid();
        DB::table('invoices')->insert(['id' => $id, 'outlet_id' => $outlet, 'visit_id' => $this->visit($outlet, $date), 'number' => 'INV-'.(++$this->seq),
            'total' => $total, 'status' => $status, 'created_at' => $date.' 10:00', 'updated_at' => $date.' 10:00']);

        return $id;
    }

    private function as(string $role)
    {
        return $this->actingAs(User::where('role', $role)->firstOrFail());
    }

    public function test_do01_revenue_up_vs_previous_period(): void
    {
        foreach (['payments', 'invoice_items', 'invoices', 'pos_sales'] as $t) {
            DB::table($t)->delete(); // tagihan demo dari seeder
        }
        $this->invoice($this->k1, 28_000_000, '2026-12-02'); // Klinik 1 Rp30 jt, Rp2 jt di antaranya di-void
        $this->invoice($this->k2, 20_000_000, '2026-12-03');
        $this->invoice($this->ap, 10_000_000, '2026-12-04');
        $this->invoice($this->k1, 2_000_000, '2026-12-05', 'void');
        $this->invoice($this->k1, 50_000_000, '2026-11-03');
        $this->invoice($this->k1, 9_000_000, '2026-11-20'); // di luar 1–7 Nov, tidak dibanding
        $this->as('owner')->get('/dashboard')->assertOk()->assertSee('Dashboard Owner')
            ->assertSee('Rp58.000.000')->assertSee('Naik 16% dari periode lalu');
    }

    public function test_do02_outlet_not_synced(): void
    {
        DB::table('outlets')->where('id', $this->k2)->update(['last_seen_at' => '2026-12-06 20:00:00']);
        config(['erp.owner_dashboard.stale_hours' => 12]);
        $this->as('owner')->get('/dashboard')->assertSee('Belum sinkron sejak 6 Des 20.00')->assertSee('Angka Klinik 2 mungkin belum lengkap.');
    }

    public function test_do03_profit_equals_finance_report(): void
    {
        $expected = \App\Core\Finance\FinanceReport::statements('2026-12-01', '2026-12-07')['net_income'];
        $this->as('owner')->get('/dashboard')->assertSee('Laba (dari laporan keuangan)')
            ->assertSee('Rp'.number_format((float) $expected, 0, ',', '.'));
    }

    public function test_do04_marketing_has_no_finance_parts(): void
    {
        $this->as('marketing')->get('/dashboard')->assertOk()->assertSee('Omzet (total tagihan)')
            ->assertDontSee('Laba (dari laporan keuangan)')->assertDontSee('Uang masuk')->assertDontSee('Belum dibayar penjamin')
            ->assertDontSee('data-owner-fee', false)->assertDontSee('data-alert="cash"', false);
        $this->as('marketing')->get('/dashboard/owner/keuangan')->assertForbidden();
        $this->as('marketing')->get('/dashboard/owner/ekspor/excel?bagian=keuangan')->assertForbidden();
        $this->as('finance')->get('/dashboard/owner/keuangan')->assertOk()->assertJsonStructure(['profit', 'collected', 'unpaid', 'fees']);
    }

    public function test_do05_single_outlet_filter(): void
    {
        $this->invoice($this->k1, 1_000_000, '2026-12-02');
        $this->invoice($this->k2, 4_000_000, '2026-12-02');
        $r = $this->as('owner')->get('/dashboard?outlet='.$this->k1)->assertSee('Laba per outlet belum tersedia')->assertSee('Rp1.000.000');
        $this->assertStringNotContainsString('Klinik 2</a>', $r->getContent());
    }

    public function test_do06_no_data_period(): void
    {
        $this->as('owner')->get('/dashboard?periode=bebas&dari=2025-01-01&sampai=2025-01-03')
            ->assertSee('Belum ada data untuk periode ini.')->assertSee('Rp0')->assertSee('Periode lalu belum ada data');
        $this->as('owner')->get('/dashboard?periode=bebas&dari=2025-01-05&sampai=2025-01-03')->assertSee('Tanggal akhir harus sama atau setelah tanggal awal.');
        $this->as('owner')->get('/dashboard?periode=bebas&dari=2024-01-01&sampai=2025-06-01')->assertSee('Pilih rentang paling lama 1 tahun.');
    }

    public function test_do07_numbers_link_to_report_with_same_period(): void
    {
        $this->as('owner')->get('/dashboard?periode=bebas&dari=2026-12-01&sampai=2026-12-07')
            ->assertSee(route('bi.index', ['dari' => '2026-12-01', 'sampai' => '2026-12-07']))
            ->assertSee(route('finance.reports', ['from' => '2026-12-01', 'to' => '2026-12-07']));
    }

    public function test_do08_cash_difference_over_limit_only(): void
    {
        $kasir = User::where('role', 'cashier')->firstOrFail();
        foreach ([[$this->ap, -75000], [$this->k1, 20000]] as [$o, $diff]) {
            DB::table('cashier_shifts')->insert(['id' => (string) Str::uuid(), 'outlet_id' => $o, 'cashier_id' => $kasir->id, 'opening_cash' => 0,
                'opened_at' => '2026-12-05 08:00', 'closed_at' => '2026-12-05 16:00', 'difference' => $diff, 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->as('owner')->get('/dashboard')->assertSee('Selisih kas Rp75.000 di Apotek, shift 5 Des')->assertDontSee('Selisih kas Rp20.000');
        $this->as('marketing')->get('/dashboard')->assertDontSee('Selisih kas');
    }

    public function test_do10_new_patient_counted_per_outlet(): void
    {
        $bayu = $this->patient('Bayu');
        $this->visit($this->k1, '2026-11-10', $bayu);
        $this->visit($this->k1, '2026-12-03', $bayu);
        $this->visit($this->k2, '2026-12-04', $bayu);
        $s = new \App\Core\Reporting\OwnerDashboard(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-07')->endOfDay(), null, true);
        $v = $s->visitsByOutlet(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-07')->endOfDay());
        $this->assertSame(['total' => 1, 'new' => 0, 'old' => 1], $v[$this->k1]);
        $this->assertSame(['total' => 1, 'new' => 1, 'old' => 0], $v[$this->k2]);
    }

    public function test_do11_mobile_layout_classes(): void
    {
        $this->as('owner')->get('/dashboard')->assertSee('grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5', false)
            ->assertSee('sticky left-0', false)->assertSee('min-h-11', false);
    }

    public function test_do12_marketing_excel_has_no_finance_rows(): void
    {
        $r = $this->as('marketing')->get('/dashboard/owner/ekspor/excel')->assertOk();
        $xml = $r->getContent();
        $this->assertStringContainsString('ss:Name="Ringkasan"', $xml);
        $this->assertStringContainsString('ss:Name="Per outlet"', $xml);
        foreach (['Laba', 'Uang masuk', 'Belum dibayar', 'Fee'] as $w) {
            $this->assertStringNotContainsString($w, $xml);
        }
        $owner = $this->as('owner')->get('/dashboard/owner/ekspor/excel')->getContent();
        $this->assertStringContainsString('Laba (dari laporan keuangan)', $owner);
        $this->as('owner')->get('/dashboard/owner/ekspor/pdf')->assertOk()->assertSee('Dashboard Owner')->assertSee('dicetak');
    }
}
