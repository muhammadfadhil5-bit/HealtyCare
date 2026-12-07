<?php

namespace Tests\Feature;

use App\Core\Outlet\DoctorMenuPolicy;
use App\Core\Outlet\ModuleResolver;
use App\Models\BillingRequest;
use App\Models\Entity;
use App\Models\ErCase;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\Tariff;
use App\Models\User;
use Tests\LocalTestCase;

/** Spec IGD & Observasi (K18): skenario IG01–IG15. */
class EmergencySpecTest extends LocalTestCase
{
    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        app(ModuleResolver::class)->flush();
        $this->doctor = User::where('role', 'doctor')->firstOrFail();
        $this->scheduleDoctor($this->doctor, 'igd');
        app(DoctorMenuPolicy::class)->flush();
    }

    private function register(array $over = []): ErCase
    {
        $this->asRole('nurse')->post('/igd/daftar', $over + ['identity_known' => '1', 'name' => 'Sari', 'birth_date' => '1990-01-01', 'sex' => 'P',
            'arrival_mode' => 'sendiri', 'complaint' => 'Nyeri dada'])->assertSessionHasNoErrors();

        return ErCase::latest('created_at')->latest('id')->firstOrFail();
    }

    private function triage(ErCase $c, string $cat): void
    {
        $this->asRole('nurse')->post("/igd/{$c->id}/triase", ['category' => $cat, 'complaint' => 'Nyeri dada', 'vitals' => ['td' => '120/80', 'nadi' => '90']])->assertSessionHasNoErrors();
    }

    private function exam(array $over = []): array
    {
        return $over + ['subjective' => 'Nyeri', 'objective' => 'Stabil', 'assessment' => 'Angina', 'plan' => 'Observasi', 'dx_primary' => 'I20.9 · Angina',
            'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-IGD')->value('id'), 'qty' => 1]]];
    }

    private function handle(ErCase $c): void
    {
        $this->actingAs($this->doctor)->post("/igd/{$c->id}/tangani")->assertRedirect("/emr/visits/{$c->visit_id}");
        $this->actingAs($this->doctor)->get("/emr/visits/{$c->visit_id}")->assertOk();
    }

    public function test_ig01_unknown_red_patient_on_top(): void
    {
        $this->register();
        $this->triage(ErCase::first(), 'hijau');
        $c = $this->register(['identity_known' => '0', 'sex' => 'L', 'estimated_age' => 40, 'arrival_mode' => 'ambulans', 'complaint' => 'Tidak sadar']);
        $this->triage($c, 'merah');
        $c->refresh();
        $this->assertMatchesRegularExpression('/^Tanpa Nama L \d\d\.\d\d$/', $c->patient->name);
        $this->assertStringStartsWith('T-', $c->patient->mrn);
        $this->assertSame('waiting_doctor', $c->status);
        $this->asRole('nurse')->get('/igd')->assertOk()->assertSeeInOrder([$c->ticket, 'Merah', $c->patient->name, 'Pasien sementara', 'Menunggu dokter', 'Hijau']);
    }

    public function test_ig01_validation_messages(): void
    {
        $this->asRole('nurse')->post('/igd/daftar', ['identity_known' => '0', 'sex' => 'L', 'arrival_mode' => 'sendiri'])
            ->assertSessionHasErrors(['complaint' => 'Isi keluhan utama.', 'estimated_age' => 'Isi perkiraan umur pasien.']);
        $c = $this->register();
        $this->asRole('nurse')->post("/igd/{$c->id}/triase", ['complaint' => 'x'])
            ->assertSessionHasErrors(['category' => 'Pilih kategori triase: Merah, Kuning, atau Hijau.', 'vitals' => 'Isi tanda vital, atau tulis alasan tidak bisa diukur.']);
        $this->asRole('nurse')->post("/igd/{$c->id}/triase", ['category' => 'merah', 'complaint' => 'x', 'vitals_reason' => 'Pasien gelisah'])->assertSessionHasNoErrors();
    }

    public function test_ig02_board_order(): void
    {
        foreach (['hijau' => 0, 'kuning' => 10, 'merah' => 20] as $cat => $min) {
            $this->travelTo(today()->setTime(1, $min));
            $c = $this->register(['name' => ucfirst($cat).' Pasien']);
            $this->triage($c, $cat);
        }
        $this->asRole('nurse')->get('/igd')->assertSeeInOrder(['Merah Pasien', 'Kuning Pasien', 'Hijau Pasien']);
    }

    public function test_ig03_lab_without_payment(): void
    {
        $lab = Entity::for('lab_tests')->newQuery()->create(['outlet_id' => $this->outlet->id, 'code' => 'LAB-DL', 'name' => 'Darah Lengkap', 'price' => 80000, 'is_active' => true]);
        $c = $this->register();
        $this->triage($c, 'kuning');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['orders' => ['lab' => [$lab->id]], 'disposition' => 'pulang', 'dispo' => ['condition' => 'Membaik']]))->assertSessionHasNoErrors();
        $this->assertSame('awaiting_sample', LabOrder::where('visit_id', $c->visit_id)->value('status'));
    }

    public function test_ig04_over_24_hours(): void
    {
        $this->travelTo(now()->subHours(25));
        $c = $this->register();
        $this->triage($c, 'kuning');
        $this->travelBack();
        $this->handle($c);
        $this->actingAs($this->doctor)->post("/igd/{$c->id}/observasi");
        $this->assertSame('observation', $c->fresh()->status);
        $this->asRole('nurse')->get('/igd')->assertSee('Lewat 24 jam');
    }

    public function test_ig05_disposition_required(): void
    {
        $c = $this->register();
        $this->triage($c, 'kuning');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam())->assertSessionHasErrors(['disposition' => 'Pilih disposisi pasien.']);
        $this->assertSame('draft', $c->visit->consultation->fresh()->status);
    }

    public function test_ig06_discharge_then_paid_closes(): void
    {
        $c = $this->register();
        $this->triage($c, 'hijau');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'pulang', 'dispo' => ['condition' => 'Membaik'],
            'prescriptions' => [['drug_name' => 'Paracetamol 500 mg', 'qty' => 10, 'instruction' => '3x1']]]))->assertSessionHasNoErrors();
        $this->assertSame('final', $c->visit->consultation->fresh()->status);
        $this->assertSame('pulang', $c->fresh()->status);
        $this->assertSame('done', $c->visit->fresh()->status);
        $inv = Invoice::where('visit_id', $c->visit_id)->firstOrFail();
        $this->payInvoice($inv, [['method' => 'tunai', 'amount' => $inv->fresh()->remaining]])->assertSessionHasNoErrors();
        $this->assertSame('done', $c->fresh()->status);
    }

    public function test_ig07_inpatient_transfer_keeps_invoice(): void
    {
        $room = Entity::for('rooms')->newQuery()->create(['code' => 'R1', 'name' => 'Kelas 1', 'class' => 'kelas1', 'rate_per_night' => 300000, 'status' => 'available', 'is_active' => true]);
        $c = $this->register();
        $this->triage($c, 'merah');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'ranap', 'dispo' => ['reason' => 'Perlu pemantauan', 'room_class' => 'kelas1']]))->assertSessionHasNoErrors();
        $this->assertSame('ranap', $c->fresh()->status);
        $inv = Invoice::where('visit_id', $c->visit_id)->firstOrFail();
        $req = \App\Models\RoomRequest::where('visit_id', $c->visit_id)->firstOrFail(); // disposisi Rawat Inap → Permintaan Kamar
        $this->asRole('ward_nurse')->post("/inpatient/permintaan/{$req->id}/terima", ['room_id' => $room->id])->assertSessionHasNoErrors();
        $this->asRole('ward_nurse')->post("/inpatient/permintaan/{$req->id}/check-in")->assertSessionHasNoErrors();
        $a = \App\Models\Admission::where('visit_id', $c->visit_id)->firstOrFail();
        $this->assertSame($inv->id, $a->invoice_id);
        $this->assertSame('done_ranap', $c->fresh()->status);
    }

    public function test_ig07_full_rooms_rejected(): void
    {
        $c = $this->register();
        $this->triage($c, 'merah');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'ranap', 'dispo' => ['reason' => 'x', 'room_class' => 'vip']]))
            ->assertSessionHasErrors(['dispo.room_class' => 'Kamar penuh. Pilih Rujuk ke RS atau Observasi.']);
    }

    public function test_ig08_referral_with_deferred_bill(): void
    {
        $c = $this->register();
        $this->triage($c, 'merah');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'dirujuk', 'dispo' => ['reason' => 'Perlu kateterisasi']]))
            ->assertSessionHasErrors(['dispo.hospital' => 'Isi RS tujuan rujukan.']);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'dirujuk', 'dispo' => ['hospital' => 'RS Harapan', 'reason' => 'Perlu kateterisasi']]))->assertSessionHasNoErrors();
        $this->actingAs($this->doctor)->get("/igd/{$c->id}/cetak/rujukan")->assertOk()->assertSee('SURAT RUJUKAN')->assertSee('RS Harapan');
        $inv = Invoice::where('visit_id', $c->visit_id)->firstOrFail();
        $this->asRole('cashier')->post("/billing/invoices/{$inv->id}/requests/deferred", ['reason' => 'Segera dirujuk', 'responsible_name' => 'Budi', 'responsible_phone' => '08123456789'])->assertSessionHasNoErrors();
        $req = BillingRequest::where('type', 'deferred')->firstOrFail();
        $this->asRole('finance')->post("/billing/approvals/{$req->id}", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertNotNull($inv->fresh()->deferred_at);
        $this->assertSame('Tertunda', $inv->fresh()->status_label);
        $this->assertTrue(\App\Models\Receivable::where('invoice_id', $inv->id)->where('payer_label', 'like', 'Pasien (Tagihan Tertunda)%')->exists());
        $this->assertSame('done', $c->fresh()->status);
    }

    public function test_ig09_forced_discharge(): void
    {
        $c = $this->register();
        $this->triage($c, 'kuning');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'aps', 'dispo' => ['reason' => 'Biaya', 'signed' => '1']]))
            ->assertSessionHasErrors(['dispo.responsible' => 'Isi nama penanggung jawab yang menandatangani pernyataan.']);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'aps', 'dispo' => ['reason' => 'Biaya', 'responsible' => 'Ani', 'signed' => '1']]))->assertSessionHasNoErrors();
        $this->actingAs($this->doctor)->get("/igd/{$c->id}/cetak/aps")->assertOk()->assertSee('APS')->assertSee('Ani');
    }

    public function test_ig10_change_category_requires_reason(): void
    {
        $c = $this->register();
        $this->triage($c, 'hijau');
        $this->asRole('nurse')->post("/igd/{$c->id}/kategori", ['category' => 'merah'])->assertSessionHasErrors(['reason' => 'Isi alasan perubahan kategori.']);
        $this->asRole('nurse')->post("/igd/{$c->id}/kategori", ['category' => 'merah', 'reason' => 'Sesak memburuk'])->assertSessionHasNoErrors();
        $this->asRole('nurse')->get("/igd/{$c->id}")->assertSee('Hijau → Merah')->assertSee('Sesak memburuk');
    }

    public function test_ig11_merge_temporary_patient(): void
    {
        $bayu = $this->makePatient(['name' => 'Bayu', 'mrn' => 'KP-01-000123']);
        $c = $this->register(['identity_known' => '0', 'sex' => 'L', 'estimated_age' => 30]);
        $temp = $c->patient;
        $this->asRole('registration')->post("/igd/pasien/{$temp->id}/gabung", ['target_id' => $bayu->id])->assertSessionHasNoErrors();
        $this->assertSame($bayu->id, $c->fresh()->patient_id);
        $this->assertSame($bayu->id, $c->visit->fresh()->patient_id);
        $this->assertSame($bayu->id, \App\Core\Emergency\ErService::resolveMrn($temp->mrn)->id);
        $this->assertNotNull($temp->fresh()); // tidak dihapus
        $this->assertTrue(\Illuminate\Support\Facades\DB::table('audit_logs')->where('action', 'patient_merged')->exists());
    }

    public function test_ig12_doctor_without_er_schedule_denied(): void
    {
        $andi = $this->doctor->replicate();
        $andi->fill(['name' => 'dr. Andi', 'email' => 'andi@test.local', 'sync_uuid' => (string) str()->uuid()])->save();
        $this->scheduleDoctor($andi, 'umum');
        app(DoctorMenuPolicy::class)->flush();
        $this->actingAs($andi)->get('/igd')->assertForbidden();
        $this->assertNotContains('IGD', array_column(app(\App\Core\Outlet\MenuBuilder::class)->build($andi), 'label'));
        app(DoctorMenuPolicy::class)->flush();
        $this->assertContains('IGD', array_column(app(\App\Core\Outlet\MenuBuilder::class)->build($this->doctor), 'label'));
    }

    public function test_ig13_nurse_cannot_fill_rme(): void
    {
        $c = $this->register();
        $this->triage($c, 'kuning');
        $this->handle($c);
        $this->asRole('nurse')->get("/emr/visits/{$c->visit_id}")->assertOk()->assertDontSee('Tetapkan Disposisi')->assertSee('RME Terkunci');
        $this->asRole('nurse')->put("/emr/visits/{$c->visit_id}", $this->exam())->assertForbidden();
        $this->asRole('nurse')->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'pulang', 'dispo' => ['condition' => 'ok']]))->assertForbidden();
    }

    public function test_ig14_doctor_handles_before_triage(): void
    {
        $c = $this->register();
        $this->handle($c);
        $this->assertSame('handled', $c->fresh()->status);
        $this->actingAs($this->doctor)->get("/emr/visits/{$c->visit_id}")->assertSee('Triase: Belum lengkap');
    }

    public function test_ig15_bpjs_pending_does_not_block(): void
    {
        $c = $this->register(['payer_type' => 'bpjs']);
        $this->assertSame('umum', $c->visit->payer_type);
        $this->assertSame('pending', $c->visit->payer_status);
        $this->handle($c);
        $this->assertSame('handled', $c->fresh()->status);
    }

    public function test_ig03_cashier_warns_pending_lab(): void
    {
        $lab = Entity::for('lab_tests')->newQuery()->create(['outlet_id' => $this->outlet->id, 'code' => 'LAB-DL', 'name' => 'Darah Lengkap', 'price' => 80000, 'is_active' => true]);
        $c = $this->register();
        $this->triage($c, 'kuning');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['orders' => ['lab' => [$lab->id]], 'disposition' => 'pulang', 'dispo' => ['condition' => 'Membaik']]))->assertSessionHasNoErrors();
        $inv = \App\Models\Invoice::where('visit_id', $c->visit_id)->first();
        $this->asRole('cashier')->get("/billing/invoices/{$inv->id}")->assertOk()->assertSee('Pemeriksaan belum dikerjakan')->assertSee('Darah Lengkap');
        $this->assertStringStartsWith('G-', $c->visit->fresh()->queue_code);
    }

    public function test_ranap_without_room_request_can_be_redisposed(): void
    {
        $c = $this->register();
        $this->triage($c, 'kuning');
        $this->handle($c);
        $this->actingAs($this->doctor)->put("/emr/visits/{$c->visit_id}/finalize", $this->exam(['disposition' => 'pulang', 'dispo' => ['condition' => 'Membaik']]))->assertSessionHasNoErrors();
        $c->refresh()->update(['status' => 'ranap', 'disposition' => 'ranap', 'disposition_data' => ['reason' => 'x', 'room_class' => 'vip']]);
        $this->actingAs($this->doctor)->get("/igd/{$c->id}")->assertOk()->assertSee('data-redispose', false);
        $this->actingAs($this->doctor)->post("/igd/{$c->id}/disposisi", ['disposition' => 'observation'])->assertSessionHasNoErrors();
        $this->assertSame('observation', $c->fresh()->status);
    }
}
