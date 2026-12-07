<?php

namespace Tests\Feature;

use App\Core\Billing\BillingService;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\QueueEntry;
use App\Models\RadOrder;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\LocalTestCase;

/** Spec Laboratorium dan Radiologi: skenario uji LR01–LR16. */
class LabRadiologySpecTest extends LocalTestCase
{
    private $gds, $kalium, $thorax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet->update(['services' => ['rawat_jalan', 'farmasi', 'laboratorium', 'radiologi']]);
        app(\App\Core\Outlet\ModuleResolver::class)->flush();
        foreach (['lab_analyst' => 'Analis', 'radiographer' => 'Radiografer'] as $role => $name) {
            User::create(['name' => "$name Tes", 'email' => "$role@tes.test", 'password' => 'password', 'role' => $role]);
        }
        $lt = Entity::for('lab_tests')->newQuery();
        $this->gds = $lt->create(['outlet_id' => $this->outlet->id, 'code' => 'LAB-GDS', 'name' => 'Gula Darah Sewaktu', 'unit' => 'mg/dL', 'price' => 25000, 'numeric' => true, 'ref_low' => 70, 'ref_high' => 199, 'is_active' => true]);
        $this->kalium = Entity::for('lab_tests')->newQuery()->create(['outlet_id' => $this->outlet->id, 'code' => 'LAB-K', 'name' => 'Kalium', 'unit' => 'mmol/L', 'price' => 45000, 'numeric' => true, 'ref_low' => 3.5, 'ref_high' => 5, 'crit_low' => 2.5, 'crit_high' => 6, 'is_active' => true]);
        $this->thorax = Entity::for('rad_exams')->newQuery()->create(['outlet_id' => $this->outlet->id, 'code' => 'RAD-THX', 'name' => 'Rontgen Thorax PA', 'price' => 150000, 'is_active' => true]);
    }

    private function bpjs(int $percent = 100, string $code = '*'): void
    {
        $ins = Entity::for('insurers')->newQuery()->create(['name' => 'BPJS Kesehatan', 'type' => 'bpjs', 'is_active' => true]);
        Entity::for('coverage_rules')->newQuery()->create(['insurer_id' => $ins->id, 'scope' => 'layanan', 'item_code' => '*', 'cover_percent' => 100, 'is_active' => true]);
        Entity::for('coverage_rules')->newQuery()->create(['insurer_id' => $ins->id, 'scope' => 'tindakan', 'item_code' => $code, 'cover_percent' => $percent, 'is_active' => true]);
    }

    private function finished(array $orders, string $payer = 'umum'): Visit
    {
        $p = $this->makePatient();
        if ($payer === 'bpjs') {
            $p->payers()->create(['type' => 'bpjs', 'provider_name' => 'BPJS Kesehatan', 'policy_no' => '000111', 'is_active' => true]);
        }
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $v = $this->completeTriage(Visit::where('patient_id', $p->id)->latest()->firstOrFail());
        $v->update(['payer_type' => $payer]);
        $this->asRole('doctor')->get("/emr/visits/{$v->id}");
        $this->asRole('doctor')->put("/emr/visits/{$v->id}/finalize", ['subjective' => 'Lemas', 'objective' => 'TD normal', 'assessment' => 'Obs. DM', 'plan' => 'Cek lab',
            'dx_primary' => 'R73.9 · Hiperglikemia', 'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-UMUM')->value('id'), 'qty' => 1]],
            'orders' => $orders])->assertSessionHasNoErrors();

        return $v->fresh();
    }

    private function pay(Visit $v): void
    {
        $inv = Invoice::where('visit_id', $v->id)->firstOrFail()->fresh();
        BillingService::addPayment($inv, 'tunai', (float) $inv->patient_due - (float) $inv->paid, null, User::where('role', 'cashier')->value('id'));
    }

    private function inQueue(Visit $v, string $stage): bool
    {
        return QueueEntry::where('visit_id', $v->id)->where('stage', $stage)->whereIn('status', QueueEntry::ACTIVE)->exists();
    }

    private function sampled(Visit $v): void
    {
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/sample", ['identity_confirmed' => 1])->assertSessionHasNoErrors();
    }

    public function test_lr01_umum_pays_first_then_enters_lab_queue(): void
    {
        $v = $this->finished(['lab' => [$this->gds->id]]);
        $this->assertSame('cashier_lab', $v->destination);
        $this->assertSame('awaiting_payment', LabOrder::where('visit_id', $v->id)->value('status'));
        $this->assertFalse($this->inQueue($v, 'lab'));
        $this->pay($v);
        $this->assertSame('awaiting_sample', LabOrder::where('visit_id', $v->id)->value('status'));
        $this->assertTrue($this->inQueue($v, 'lab'));
    }

    public function test_lr02_bpjs_fully_covered_goes_straight_to_lab(): void
    {
        $this->bpjs();
        $v = $this->finished(['lab' => [$this->gds->id]], 'bpjs');
        $this->assertSame('lab', $v->destination);
        $this->assertSame('awaiting_sample', LabOrder::where('visit_id', $v->id)->value('status'));
        $this->assertTrue($this->inQueue($v, 'lab'));
    }

    public function test_lr03_unpaid_sample_is_rejected_on_server(): void
    {
        $v = $this->finished(['lab' => [$this->gds->id]]);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/sample", ['identity_confirmed' => 1])
            ->assertSessionHasErrors(['payment' => 'Order belum dibayar. Arahkan pasien ke kasir dulu.']);
        $this->assertSame('awaiting_payment', LabOrder::where('visit_id', $v->id)->value('status'));
    }

    public function test_lr04_sample_needs_identity_and_prints_label(): void
    {
        $v = $this->finished(['lab' => [$this->gds->id]]);
        $this->pay($v);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/sample")
            ->assertSessionHasErrors(['identity_confirmed' => 'Konfirmasi nama dan tanggal lahir pasien sebelum melanjutkan.']);
        $this->sampled($v);
        $o = LabOrder::where('visit_id', $v->id)->first();
        $this->assertSame('sampled', $o->status);
        $this->assertSame('Analis Tes', $o->sampled_by_name);
        $this->assertNotNull($o->sampled_at);
        $this->asRole('lab_analyst')->get("/lab/visits/{$v->id}/label")->assertOk()->assertSee($o->sample_code)->assertSee($v->patient->name);
    }

    public function test_lr05_lr06_device_and_typed_results_then_validation(): void
    {
        $v = $this->finished(['lab' => [$this->gds->id, $this->kalium->id]]);
        $this->pay($v);
        $this->sampled($v);
        $gds = LabOrder::where('visit_id', $v->id)->where('test_id', $this->gds->id)->first();
        $k = LabOrder::where('visit_id', $v->id)->where('test_id', $this->kalium->id)->first();
        $this->asRole('lab_analyst')->postJson('/lab/device-results', ['sample_code' => $gds->sample_code, 'test_code' => 'LAB-GDS', 'value' => '182'])->assertOk();
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/validate")->assertSessionHasErrors(["values.{$k->id}" => 'Isi hasil Kalium sebelum validasi.']);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/results", ['values' => [$k->id => 'abc']])
            ->assertSessionHasErrors(["values.{$k->id}" => 'Hasil Kalium harus berupa angka, mis. 182 atau 4,5.']);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/results", ['values' => [$k->id => '4,2']])->assertSessionHasNoErrors();
        // LR06: belum divalidasi → RME menampilkan "Menunggu validasi"
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('Menunggu validasi')->assertDontSee('182 mg/dL');
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/validate")->assertSessionHasNoErrors();
        $this->assertSame('alat', $gds->fresh()->result_source);
        $this->assertSame('diketik', $k->fresh()->result_source);
        $this->assertSame('validated', $gds->fresh()->status);
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('182');
    }

    public function test_lr07_critical_value_is_flagged(): void
    {
        $v = $this->finished(['lab' => [$this->kalium->id]]);
        $this->pay($v);
        $this->sampled($v);
        $k = LabOrder::where('visit_id', $v->id)->first();
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/results", ['values' => [$k->id => '6,8']]);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/validate");
        $this->assertSame('kritis', $k->fresh()->result_flag);
        $this->asRole('lab_analyst')->get("/lab/visits/{$v->id}")->assertSee('Kritis');
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('Kritis');
        $this->asRole('lab_analyst')->get("/lab/visits/{$v->id}/print")->assertSee('Kritis');
    }

    private function validatedGds(string $value = '182'): Visit
    {
        $v = $this->finished(['lab' => [$this->gds->id]]);
        $this->pay($v);
        $this->sampled($v);
        $o = LabOrder::where('visit_id', $v->id)->first();
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/results", ['values' => [$o->id => $value]]);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/validate");

        return $v;
    }

    public function test_lr08_lr10_new_visit_keeps_old_result_in_history(): void
    {
        $v = $this->validatedGds();
        $this->travel(1)->days();
        $this->asRole('registration')->post("/patients/{$v->patient_id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $v2 = $this->completeTriage(Visit::where('patient_id', $v->patient_id)->where('id', '!=', $v->id)->firstOrFail());
        $this->asRole('doctor')->get("/emr/visits/{$v2->id}")->assertSee('Gula Darah Sewaktu: 182');
        $this->assertSame(1, LabOrder::where('visit_id', $v->id)->count()); // order lama tetap
    }

    public function test_lr09_correction_needs_reason_and_keeps_version(): void
    {
        $v = $this->validatedGds('125');
        $o = LabOrder::where('visit_id', $v->id)->first();
        $this->asRole('lab_analyst')->post("/lab/orders/{$o->id}/correct", ['value' => '135'])->assertSessionHasErrors(['reason' => 'Isi alasan koreksi.']);
        $this->asRole('lab_analyst')->post("/lab/orders/{$o->id}/correct", ['value' => '135', 'reason' => 'Salah ketik'])->assertSessionHasNoErrors();
        $o->refresh();
        $this->assertSame('125', $o->versions[0]['value']);
        $this->assertTrue($o->corrected);
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('135')->assertSee('Dikoreksi');
    }

    public function test_lr11_cancel_before_sample_only(): void
    {
        $v = $this->finished(['lab' => [$this->gds->id]]);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/cancel", ['reason' => 'Pasien menolak'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', LabOrder::where('visit_id', $v->id)->value('status'));
        $this->assertEquals(0, (float) Invoice::where('visit_id', $v->id)->first()->items()->where('description', 'like', '%Lab:%')->sum('amount')); // tagihan lab dinetralkan

        $v2 = $this->finished(['lab' => [$this->gds->id]]);
        $this->pay($v2);
        $this->sampled($v2);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v2->id}/cancel", ['reason' => 'x'])->assertStatus(409);
    }

    public function test_lr12_partly_covered_pays_uncovered_part_first(): void
    {
        $this->bpjs(100, 'LAB-GDS');
        $v = $this->finished(['lab' => [$this->gds->id, $this->kalium->id]], 'bpjs');
        $this->assertSame('cashier_lab', $v->destination);
        $this->assertFalse($this->inQueue($v, 'lab'));
        $this->pay($v);
        $this->assertTrue($this->inQueue($v, 'lab'));
    }

    public function test_lr13_lr14_radiology_until_reading(): void
    {
        Storage::fake('local');
        $this->bpjs();
        $v = $this->finished(['rad' => [$this->thorax->id]], 'bpjs');
        $o = RadOrder::where('visit_id', $v->id)->firstOrFail();
        $this->assertSame('awaiting_exam', $o->status);
        $this->asRole('radiographer')->post("/radiology/orders/{$o->id}/start")->assertSessionHasErrors(['identity_confirmed' => 'Konfirmasi nama dan tanggal lahir pasien sebelum melanjutkan.']);
        $this->asRole('radiographer')->post("/radiology/orders/{$o->id}/start", ['identity_confirmed' => 1]);
        $this->assertSame('in_exam', $o->fresh()->status);
        $this->asRole('radiographer')->post("/radiology/orders/{$o->id}/ready")->assertSessionHasErrors(['images' => 'Unggah minimal satu gambar.']);
        $this->asRole('radiographer')->post("/radiology/orders/{$o->id}/upload", ['images' => [UploadedFile::fake()->image('thorax.jpg')]])->assertSessionHasNoErrors();
        $this->asRole('radiographer')->post("/radiology/orders/{$o->id}/ready")->assertSessionHasNoErrors();
        $this->assertSame('awaiting_reading', $o->fresh()->status);

        $this->asRole('doctor')->get('/emr/records')->assertSee('Menunggu dibaca')->assertSee('Baca');
        $this->asRole('doctor')->post("/emr/readings/{$o->id}", ['findings' => 'Cor normal', 'impression' => ''])
            ->assertSessionHasErrors(['findings' => 'Isi Temuan dan Kesan sebelum menyimpan bacaan.']);
        $this->asRole('doctor')->post("/emr/readings/{$o->id}", ['findings' => 'Cor dan pulmo normal', 'impression' => 'Thorax normal'])->assertSessionHasNoErrors();
        $this->assertSame('done', $o->fresh()->status);
        $this->assertSame('final', $v->fresh()->consultation->status);
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('Thorax normal');
    }

    public function test_lr15_validation_is_local_and_queued_for_sync(): void
    {
        $v = $this->validatedGds();
        $id = LabOrder::where('visit_id', $v->id)->value('id');
        $this->assertTrue(\Illuminate\Support\Facades\DB::table('sync_outbox')->where('entity_id', $id)->exists());
    }

    public function test_lr16_separate_queues_same_ticket_and_location(): void
    {
        $this->bpjs();
        $v = $this->finished(['lab' => [$this->gds->id], 'rad' => [$this->thorax->id]], 'bpjs');
        $lab = QueueEntry::where('visit_id', $v->id)->where('stage', 'lab')->firstOrFail();
        $rad = QueueEntry::where('visit_id', $v->id)->where('stage', 'rad')->firstOrFail();
        $this->assertSame($lab->queue_code, $rad->queue_code);
        $this->assertSame('Laboratorium & Radiologi', $v->fresh()->locationLabel());
        $this->sampled($v);
        $this->assertSame('Radiologi', $v->fresh()->locationLabel());
    }

    public function test_cbc_panel_flags_each_parameter(): void
    {
        $dl = \App\Models\LabTest::create(['outlet_id' => $this->outlet->id, 'code' => 'LAB-DL', 'name' => 'Darah Lengkap', 'price' => 75000, 'numeric' => true,
            'components' => \App\Core\Lab\SupportOrders::CBC, 'is_active' => true]);
        $v = $this->finished(['lab' => [$dl->id]]);
        $this->pay($v);
        $this->sampled($v);
        $o = LabOrder::where('visit_id', $v->id)->first();
        $this->asRole('lab_analyst')->get("/lab/visits/{$v->id}")->assertOk()->assertSee('Hemoglobin')->assertSee('12–16');
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/results", ['values' => [$o->id => ['HB' => 'abc']]])->assertSessionHasErrors("values.{$o->id}.HB");
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/results", ['values' => [$o->id => ['HB' => '10,2', 'LEU' => '7']]])->assertSessionHasNoErrors();
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/validate")->assertSessionHasErrors("values.{$o->id}");
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/results", ['values' => [$o->id => ['ERI' => '4,5', 'HCT' => '40', 'PLT' => '30']]])->assertSessionHasNoErrors();
        $o->refresh();
        $rows = collect($o->result_components)->keyBy('code');
        $this->assertSame('rendah', $rows['HB']['flag']);
        $this->assertSame('normal', $rows['LEU']['flag']);
        $this->assertSame('kritis', $rows['PLT']['flag']);
        $this->assertSame('kritis', $o->result_flag);
        $this->asRole('lab_analyst')->post("/lab/visits/{$v->id}/validate")->assertSessionHasNoErrors();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('Hemoglobin 10,2 g/dL (Rendah)');
        $this->asRole('lab_analyst')->get("/lab/visits/{$v->id}/print")->assertSee('Trombosit')->assertSee('150–400');
        $this->asRole('lab_analyst')->post("/lab/orders/{$o->id}/correct", ['components' => ['PLT' => '250'], 'reason' => 'Salah ketik'])->assertSessionHasNoErrors();
        $o->refresh();
        $this->assertSame('rendah', $o->result_flag);
        $this->assertSame('10,2', collect($o->result_components)->firstWhere('code', 'HB')['value']);
        $this->assertSame('30', collect($o->versions[0]['components'])->firstWhere('code', 'PLT')['value']);
    }

    public function test_two_person_rule_for_lab_validation(): void
    {
        $v = $this->finished(['lab' => [$this->gds->id]]);
        $this->pay($v);
        $this->sampled($v);
        $o = LabOrder::where('visit_id', $v->id)->first();
        $a = User::where('role', 'lab_analyst')->first();
        $this->actingAs($a)->post("/lab/visits/{$v->id}/results", ['values' => [$o->id => '150']])->assertSessionHasNoErrors();
        $this->assertSame($a->id, (int) $o->fresh()->result_by);
        // Satu-satunya analis: boleh validasi sendiri, ditandai.
        $this->actingAs($a)->post("/lab/visits/{$v->id}/validate")->assertSessionHasNoErrors();
        $this->assertTrue($o->fresh()->self_validated);

        $v2 = $this->finished(['lab' => [$this->gds->id]]);
        $this->pay($v2);
        $this->sampled($v2);
        $o2 = LabOrder::where('visit_id', $v2->id)->first();
        $b = User::create(['name' => 'Analis Dua', 'email' => 'lab2@tes.test', 'password' => 'password', 'role' => 'lab_analyst', 'outlet_id' => $a->outlet_id ?? $this->outlet->id]);
        $a->update(['outlet_id' => $b->outlet_id]);
        $this->actingAs($a)->post("/lab/visits/{$v2->id}/results", ['values' => [$o2->id => '150']]);
        $this->actingAs($a)->get("/lab/visits/{$v2->id}")->assertSee('Validasi harus oleh analis lain');
        $this->actingAs($a)->post("/lab/visits/{$v2->id}/validate")->assertSessionHasErrors('validate');
        $this->assertSame('resulted', $o2->fresh()->status);
        $this->actingAs($b)->post("/lab/visits/{$v2->id}/validate")->assertSessionHasNoErrors();
        $this->assertSame('validated', $o2->fresh()->status);
        $this->assertFalse($o2->fresh()->self_validated);
    }
}
