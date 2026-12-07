<?php

namespace Tests\Feature;

use App\Core\Inventory\StockService;
use App\Models\BillingRequest;
use App\Models\Dispensing;
use App\Models\Entity;
use App\Models\ErCase;
use App\Models\Invoice;
use App\Models\PharmacyRequest;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Tests\LocalTestCase;

/** Spec Farmasi Klinik: skenario FA01–FA16. */
class PharmacySpecTest extends LocalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet->update(['services' => ['rawat_jalan', 'farmasi', 'igd', 'rawat_inap']]);
        app(\App\Core\Outlet\ModuleResolver::class)->flush();
        Tariff::firstOrCreate(['code' => 'RACIK'], ['name' => 'Biaya racik', 'category' => 'lainnya', 'price' => 5000]);
    }

    private function item(string $code, string $name, float $price = 1000, ?string $generic = null, float $min = 0): object
    {
        return Entity::for('items')->newQuery()->create(['code' => $code, 'name' => $name, 'category' => 'obat', 'unit' => 'tablet', 'price_sell' => $price,
            'generic_name' => $generic, 'min_stock' => $min, 'is_active' => true]);
    }

    private function stock(object $item, float $qty, string $batch = 'B1', string $exp = '2030-01-01'): void
    {
        StockService::receive($this->outlet->id, $item->id, $qty, $batch, $exp, 'distribution_in');
    }

    private function patient()
    {
        return $this->makePatient(['name' => 'Bayu Saputra', 'birth_date' => '1992-03-04']);
    }

    /** Kunjungan poli umum selesai dengan resep. */
    private function rx(array $prescriptions, array $extra = [], string $payer = 'umum'): Dispensing
    {
        $p = $this->patient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => $payer, 'payer_verification' => 'verified'])->assertSessionHasNoErrors();
        $v = $this->completeTriage(Visit::where('patient_id', $p->id)->latest('created_at')->firstOrFail());
        $doctor = User::where('role', 'doctor')->first();
        $this->actingAs($doctor)->get("/emr/visits/{$v->id}");
        $this->actingAs($doctor)->put("/emr/visits/{$v->id}/finalize", $extra + ['subjective' => 'Demam', 'objective' => 'Suhu 38', 'assessment' => 'Febris', 'plan' => 'Obat',
            'dx_primary' => 'R50.9 · Demam', 'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-UMUM')->value('id'), 'qty' => 1]], 'prescriptions' => $prescriptions])->assertSessionHasNoErrors();

        return Dispensing::where('visit_id', $v->id)->firstOrFail();
    }

    private function line(object $item, float $qty, string $instr = '3 x 1 sesudah makan'): array
    {
        return ['drug_name' => $item->name, 'item_id' => $item->id, 'qty' => $qty, 'instruction' => $instr];
    }

    private function pay(Dispensing $d): Invoice
    {
        $this->asRole('cashier')->post('/billing/shift/open', ['opening_cash' => 100000]);
        $inv = Invoice::where('visit_id', $d->visit_id)->firstOrFail();
        if ($inv->remaining > 0) {
            $this->asRole('cashier')->post("/billing/invoices/{$inv->id}/accept", ['rows' => [['payer_type' => 'pasien', 'method' => 'tunai', 'amount' => $inv->remaining, 'cash_received' => $inv->remaining]]])->assertSessionHasNoErrors();
        }

        return $inv->fresh();
    }

    private function prepare(Dispensing $d)
    {
        $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/siapkan")->assertSessionHasNoErrors();

        return $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/selesai");
    }

    private function handOver(Dispensing $d, array $over = [])
    {
        return $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/serahkan", $over + ['ticket' => $d->visit->queue_code, 'birth_date' => '1992-03-04', 'picker' => 'pasien']);
    }

    public function test_fa01_non_compound_to_dispensed(): void
    {
        $para = $this->item('PCT', 'Paracetamol 500 mg', 500);
        $this->stock($para, 20, 'B2', '2031-01-01');
        $this->stock($para, 15, 'B1', '2029-06-01');
        $d = $this->rx([$this->line($para, 10)]);
        $this->assertSame('awaiting_validation', $d->status);
        $this->assertTrue(Invoice::where('visit_id', $d->visit_id)->first()->items()->where('code', 'PCT')->exists());
        $this->asRole('cashier')->get('/billing/invoices/'.Invoice::where('visit_id', $d->visit_id)->value('id'))->assertSee('Validasi Resep')->assertSee('Stok cukup');
        $this->pay($d);
        $this->assertSame('queued', $d->fresh()->status);
        $this->asRole('pharmacist')->get('/pharmacy')->assertSee('Bayu Saputra');
        $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/siapkan");
        $this->asRole('pharmacist')->get("/pharmacy/resep/{$d->id}/etiket")->assertOk()->assertSee('Paracetamol 500 mg')->assertSee('10 tablet')->assertSee('3 x 1 sesudah makan')->assertDontSee('Bayu');
        $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/selesai")->assertSessionHasNoErrors();
        $this->assertSame('ready', $d->fresh()->status);
        $this->assertEquals(5, collect(StockService::batches($this->outlet->id, $para->id))->firstWhere('batch_no', 'B1')['qty']); // FEFO: B1 (ED terdekat)
        $this->handOver($d->fresh())->assertSessionHasNoErrors();
        $this->assertSame('dispensed', $d->fresh()->status);
    }

    public function test_fa02_compound(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $b = $this->item('B', 'Obat B', 2000);
        $this->stock($a, 20);
        $this->stock($b, 20);
        $d = $this->rx([], ['compounds' => [['name' => 'Puyer batuk', 'form' => 'bungkus', 'count' => 10, 'instruction' => '3 x 1 bungkus',
            'components' => [['item_id' => $a->id, 'qty' => 0.5], ['item_id' => $b->id, 'qty' => 1]]]]]);
        $this->assertTrue(Invoice::where('visit_id', $d->visit_id)->first()->items()->where('code', 'RACIK')->where('qty', 1)->where('amount', 5000)->exists());
        $this->pay($d);
        $this->prepare($d)->assertSessionHasNoErrors();
        $this->assertEquals(15, StockService::balance($this->outlet->id, $a->id));
        $this->assertEquals(10, StockService::balance($this->outlet->id, $b->id));
        $this->assertSame(User::where('role', 'pharmacist')->value('name'), $d->fresh()->lines[0]['compounder']);
    }

    /** Simulasi: komponen racikan habis → kasir bisa mengganti komponen (sebelumnya alur buntu). */
    public function test_compound_component_out_of_stock_can_be_substituted(): void
    {
        $ctm = $this->item('CTMA', 'CTM merk A', 200, 'Chlorpheniramine');
        $ctmB = $this->item('CTMB', 'CTM merk B', 250, 'Chlorpheniramine');
        $ant = $this->item('ANT', 'Antasida', 300);
        $this->stock($ctmB, 50);
        $this->stock($ant, 50);
        $d = $this->rx([], ['compounds' => [['name' => 'Puyer batuk', 'form' => 'puyer', 'count' => 6, 'instruction' => '3 x 1',
            'components' => [['item_id' => $ctm->id, 'qty' => 3], ['item_id' => $ant->id, 'qty' => 3]]]]]);
        $inv = Invoice::where('visit_id', $d->visit_id)->first();
        $this->asRole('cashier')->get("/billing/invoices/{$inv->id}")->assertSee('Komponen kurang')->assertSee('Ganti komponen');
        $this->pay($d);
        $this->prepare($d)->assertSessionHasErrors();
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/substitute", ['component' => 0, 'item_id' => $ctmB->id, 'reason' => 'Stok kosong'])->assertSessionHasNoErrors();
        $this->assertSame($ctmB->id, $d->fresh()->lines[0]['components'][0]['item_id']);
        $this->prepare($d)->assertSessionHasNoErrors();
        $this->assertEquals(32, StockService::balance($this->outlet->id, $ctmB->id));
    }

    public function test_fa03_substitute_same_ingredient(): void
    {
        $a = $this->item('AMOXA', 'Amoxicillin merk A', 3550, 'Amoxicillin');
        $b = $this->item('AMOXB', 'Amoxicillin merk B', 4200, 'Amoxicillin');
        $this->stock($b, 50);
        $d = $this->rx([$this->line($a, 10)]);
        $inv = Invoice::where('visit_id', $d->visit_id)->first();
        $total = (float) $inv->total;
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/substitute", ['item_id' => $b->id, 'reason' => ''])->assertSessionHasErrors(['reason' => 'Isi alasan penggantian obat.']);
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/substitute", ['item_id' => $b->id, 'reason' => 'Stok kosong'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertEquals($total, (float) $inv->fresh()->total);
        $this->assertSame('Amoxicillin merk A', $d->original_lines[0]['item_name']);
        $this->assertSame('Amoxicillin merk B', $d->lines[0]['item_name']);
        $this->asRole('doctor')->get("/emr/records/visits/{$d->visit_id}")->assertSee('Amoxicillin merk B')->assertSee('Stok kosong');
    }

    public function test_fa04_no_equivalent_needs_doctor(): void
    {
        $x = $this->item('X', 'Obat X', 5000);
        $y = $this->item('Y', 'Obat Y', 7000);
        $this->stock($y, 30);
        $d = $this->rx([$this->line($x, 10)]);
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/substitute", ['item_id' => $y->id, 'reason' => 'Stok kosong'])
            ->assertSessionHasErrors(['doctor_id' => 'Penggantian dengan kandungan berbeda wajib persetujuan dokter. Isi nama dokter, cara, dan jam persetujuan.']);
        $doctor = User::where('role', 'doctor')->first();
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/substitute", ['item_id' => $y->id, 'reason' => 'Stok kosong', 'doctor_id' => $doctor->id, 'approval_method' => 'telepon', 'approved_at' => '10:15'])->assertSessionHasNoErrors();
        $sub = $d->fresh()->lines[0]['substitution'];
        $this->assertSame([$doctor->name, 'telepon'], [$sub['doctor_name'], $sub['approval_method']]);
        $this->assertEquals(70000, (float) Invoice::where('visit_id', $d->visit_id)->first()->items()->where('scope', 'obat')->sum('amount')); // PT-3: harga ikut pengganti
    }

    public function test_fa05_consult_stopped(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $this->stock($a, 50);
        $d = $this->rx([$this->line($a, 10)]);
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/consult", ['problem' => 'Interaksi', 'consult_doctor_id' => User::where('role', 'doctor')->value('id'), 'decision' => 'dihentikan', 'at' => '10:00'])->assertSessionHasNoErrors();
        $d->refresh();
        $this->assertSame('stopped', $d->lines[0]['status']);
        $this->assertSame('active', $d->original_lines[0]['status']);
        $this->assertEquals(0, (float) Invoice::where('visit_id', $d->visit_id)->first()->items()->where('scope', 'obat')->sum('amount'));
    }

    public function test_fa06_not_paid_not_in_queue(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $this->stock($a, 50);
        $d = $this->rx([$this->line($a, 10)]);
        $this->asRole('pharmacist')->get('/pharmacy')->assertDontSee('Bayu Saputra');
        $this->asRole('pharmacist')->post("/pharmacy/resep/{$d->id}/siapkan")->assertSessionHasErrors(['prepare' => 'Tagihan belum lunas. Resep belum bisa disiapkan.']);
    }

    public function test_fa07_wrong_birth_date(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $this->stock($a, 50);
        $d = $this->rx([$this->line($a, 10)]);
        $this->pay($d);
        $this->prepare($d);
        $this->handOver($d->fresh(), ['birth_date' => '1990-01-01'])->assertSessionHasErrors(['birth_date' => 'Tanggal lahir tidak cocok. Obat tidak bisa diserahkan.']);
        $this->handOver($d->fresh(), ['ticket' => 'U999'])->assertSessionHasErrors(['ticket' => 'Nomor tiket tidak cocok dengan resep ini.']);
        $this->handOver($d->fresh(), ['picker' => 'keluarga'])->assertSessionHasErrors(['picker_name' => 'Isi nama dan hubungan pengambil dengan pasien.']);
        $this->assertSame('ready', $d->fresh()->status);
    }

    public function test_fa08_expired_batch_skipped(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $this->stock($a, 20, 'B1', now()->subDay()->toDateString());
        $this->stock($a, 5, 'B2', now()->addMonth()->toDateString());
        $d = $this->rx([$this->line($a, 3)]);
        $this->pay($d);
        $this->prepare($d)->assertSessionHasNoErrors();
        $b = collect(StockService::batches($this->outlet->id, $a->id))->keyBy('batch_no');
        $this->assertEquals([20, 2], [$b['B1']['qty'], $b['B2']['qty']]);
    }

    public function test_fa09_stock_changed_before_prepare(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $this->stock($a, 12);
        $d = $this->rx([$this->line($a, 10)]);
        $this->pay($d);
        StockService::issue($this->outlet->id, $a->id, 10, 'adjustment_out');
        $this->prepare($d)->assertSessionHasErrors(['stock' => 'Stok Obat A di depo tinggal 2. Lapor ke kasir untuk penggantian.']);
    }

    public function test_fa10_igd_prescription_queued_unpaid(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $this->stock($a, 50);
        $doctor = User::where('role', 'doctor')->first();
        $this->scheduleDoctor($doctor, 'igd');
        $this->asRole('nurse')->post('/igd/daftar', ['identity_known' => '1', 'name' => 'Sari', 'birth_date' => '1990-01-01', 'sex' => 'P', 'arrival_mode' => 'sendiri', 'complaint' => 'Nyeri']);
        $c = ErCase::firstOrFail();
        $this->asRole('nurse')->post("/igd/{$c->id}/triase", ['category' => 'kuning', 'complaint' => 'Nyeri', 'vitals' => ['td' => '120/80']]);
        $this->actingAs($doctor)->post("/igd/{$c->id}/tangani");
        $this->actingAs($doctor)->get("/emr/visits/{$c->visit_id}");
        $this->actingAs($doctor)->put("/emr/visits/{$c->visit_id}/finalize", ['subjective' => 'Nyeri', 'objective' => 'Stabil', 'assessment' => 'Nyeri', 'plan' => 'Obat', 'dx_primary' => 'R52.9 · Nyeri',
            'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-IGD')->value('id'), 'qty' => 1]], 'prescriptions' => [$this->line($a, 5)],
            'disposition' => 'pulang', 'dispo' => ['condition' => 'Membaik']])->assertSessionHasNoErrors();
        $d = Dispensing::where('visit_id', $c->visit_id)->firstOrFail();
        $this->assertSame('queued', $d->status);
        $this->asRole('pharmacist')->get('/pharmacy')->assertSee('Sari');
    }

    public function test_fa11_fill_ward_stock(): void
    {
        $a = $this->item('CEFT', 'Ceftriaxone 1 g', 25000);
        $this->stock($a, 50);
        $this->asRole('pharmacist')->post('/pharmacy/stok/isi-ruangan', ['item_id' => $a->id, 'qty' => 20])->assertSessionHasNoErrors();
        $this->assertEquals(30, StockService::balance($this->outlet->id, $a->id));
        $this->assertEquals(20, StockService::balance($this->outlet->id, $a->id, 'ward'));
    }

    public function test_fa12_request_with_discrepancy(): void
    {
        $a = $this->item('PCT', 'Paracetamol 500 mg', 500, null, 50);
        $this->stock($a, 40);
        $this->asRole('pharmacist')->get('/pharmacy/permintaan')->assertSee('Paracetamol 500 mg')->assertSee('Kirim Permintaan');
        $r = PharmacyRequest::firstOrFail();
        $this->assertSame('draft', $r->status);
        $this->assertEquals(60, $r->lines[0]['suggested']); // 2 × 50 − 40
        $this->asRole('pharmacist')->post("/pharmacy/permintaan/{$r->id}/kirim", ['qty' => [$a->id => 100]])->assertSessionHasNoErrors();
        $this->assertSame('sent', $r->fresh()->status);
        $this->asRole('pharmacist')->get('/pharmacy/permintaan')->assertSee('menunggu koneksi');
        $dist = Entity::for('distributions')->newQuery()->create(['dist_no' => 'SJ-1', 'outlet_id' => $this->outlet->id, 'item_id' => $a->id, 'qty' => 100, 'batch_no' => 'N1', 'expiry' => '2031-01-01', 'status' => 'sent', 'is_active' => true]);
        $this->asRole('pharmacist')->post('/pharmacy/penerimaan', ['request_id' => $r->id, 'rows' => [$dist->id => ['received' => '']]])->assertSessionHasErrors(["rows.{$dist->id}.received" => 'Isi jumlah fisik yang diterima untuk setiap batch.']);
        $this->asRole('pharmacist')->post('/pharmacy/penerimaan', ['request_id' => $r->id, 'rows' => [$dist->id => ['received' => 90]]])->assertSessionHasErrors(["rows.{$dist->id}.note" => 'Ada selisih 10. Isi keterangan selisih.']);
        $this->asRole('pharmacist')->post('/pharmacy/penerimaan', ['request_id' => $r->id, 'rows' => [$dist->id => ['received' => 90, 'note' => 'Kurang 1 box']]])->assertSessionHasNoErrors();
        $this->assertEquals(130, StockService::balance($this->outlet->id, $a->id));
        $this->assertSame('received_diff', $r->fresh()->status);
        $this->assertDatabaseHas('goods_receipts', ['dist_no' => 'SJ-1', 'received' => 90, 'note' => 'Kurang 1 box']);
        $this->assertTrue(DB::table('sync_outbox')->where('entity', 'goods_receipts')->exists()); // selisih terkirim ke pusat lewat sync
    }

    public function test_fa13_bpjs_uncovered_drug(): void
    {
        $a = $this->item('VIT', 'Vitamin C', 2000);
        $this->stock($a, 50);
        $p = $this->patient();
        $ins = Entity::for('insurers')->newQuery()->create(['name' => 'BPJS Kesehatan', 'type' => 'bpjs', 'is_active' => true]);
        Entity::for('coverage_rules')->newQuery()->create(['scope' => 'layanan', 'item_code' => '*', 'insurer_id' => $ins->id, 'cover_percent' => 100, 'is_active' => true]);
        $p->payers()->create(['type' => 'bpjs', 'provider_name' => 'BPJS Kesehatan', 'policy_no' => '0001', 'is_active' => true, 'priority' => 1]);
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'bpjs', 'payer_verification' => 'verified']);
        $v = $this->completeTriage(Visit::where('patient_id', $p->id)->firstOrFail());
        $doctor = User::where('role', 'doctor')->first();
        $this->actingAs($doctor)->get("/emr/visits/{$v->id}");
        $this->actingAs($doctor)->put("/emr/visits/{$v->id}/finalize", ['subjective' => 'a', 'objective' => 'b', 'assessment' => 'c', 'plan' => 'd', 'dx_primary' => 'R50.9 · Demam',
            'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-UMUM')->value('id'), 'qty' => 1]], 'prescriptions' => [$this->line($a, 5)]]);
        $d = Dispensing::firstOrFail();
        $this->assertSame('awaiting_validation', $d->status);
        $inv = $this->pay($d);
        $this->assertEquals(10000, (float) $inv->paid);
        $this->assertSame('queued', $d->fresh()->status);
    }

    public function test_fa14_patient_return(): void
    {
        $a = $this->item('A', 'Obat A', 1000);
        $this->stock($a, 50, 'B9');
        $d = $this->rx([$this->line($a, 10)]);
        $inv = $this->pay($d);
        $this->prepare($d);
        $this->handOver($d->fresh());
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/return", ['qty' => 4, 'refund_method' => 'tunai', 'reason' => 'Tidak jadi'])->assertSessionHasErrors(['sealed' => 'Obat hanya bisa diretur bila utuh dan bersegel.']);
        $this->asRole('cashier')->post("/billing/rx/{$d->id}/0/return", ['qty' => 4, 'sealed' => '1', 'refund_method' => 'tunai', 'reason' => 'Tidak jadi'])->assertSessionHasNoErrors();
        $req = BillingRequest::where('type', 'drug_return')->firstOrFail();
        $this->asRole('finance')->post("/billing/approvals/{$req->id}", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertEquals(44, collect(StockService::batches($this->outlet->id, $a->id))->firstWhere('batch_no', 'B9')['qty']);
        $this->assertSame('partially_returned', $d->fresh()->status);
        $this->assertTrue(\App\Models\Payment::where('invoice_id', $inv->id)->where('kind', 'refund')->where('amount', -4000)->exists());
    }

    public function test_fa15_offline_dispense_and_request(): void
    {
        $a = $this->item('A', 'Obat A', 1000, null, 100);
        $this->stock($a, 30);
        $d = $this->rx([$this->line($a, 10)]);
        $this->pay($d);
        $this->prepare($d);
        $this->handOver($d->fresh())->assertSessionHasNoErrors();
        $r = PharmacyRequest::firstOrFail(); // dibuat otomatis setelah stok ≤ minimum
        $this->asRole('pharmacist')->post("/pharmacy/permintaan/{$r->id}/kirim")->assertSessionHasNoErrors();
        $this->assertTrue(\App\Core\Pharmacy\DepotService::awaitingConnection($r->fresh()));
    }

    public function test_fa16_pharmacist_cannot_substitute(): void
    {
        $a = $this->item('AMOXA', 'Amoxicillin merk A', 3550, 'Amoxicillin');
        $b = $this->item('AMOXB', 'Amoxicillin merk B', 4200, 'Amoxicillin');
        $this->stock($b, 50);
        $d = $this->rx([$this->line($a, 10)]);
        $this->asRole('pharmacist')->post("/billing/rx/{$d->id}/0/substitute", ['item_id' => $b->id, 'reason' => 'Stok kosong'])->assertForbidden();
        $this->asRole('pharmacist')->get("/pharmacy/resep/{$d->id}")->assertStatus(409);
        $this->assertSame('Amoxicillin merk A', $d->fresh()->lines[0]['item_name']);
    }
}
