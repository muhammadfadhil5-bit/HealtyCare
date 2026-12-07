<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\ErCase;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalTestCase;

/** Spec Rujukan (K10): skenario RJ-U01–RJ-U15. */
class ReferralSpecTest extends LocalTestCase
{
    private object $rsud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet->update(['services' => ['rawat_jalan', 'poli_gigi', 'farmasi', 'igd']]);
        app(\App\Core\Outlet\ModuleResolver::class)->flush();
        Tariff::firstOrCreate(['code' => 'ADM-RUJUK'], ['name' => 'Administrasi surat rujukan', 'category' => 'lainnya', 'price' => 15000]);
        $this->rsud = Entity::for('facilities')->newQuery()->create(['code' => 'RSUD', 'name' => 'RSUD Kota', 'type' => 'rs', 'is_active' => true]);
    }

    private function patient(): Patient
    {
        return $this->makePatient(['name' => 'Bayu Saputra', 'birth_date' => '1992-03-04', 'nik' => '3201010101010001']);
    }

    private function visit(?Patient $p = null, string $payer = 'umum'): Visit
    {
        $p ??= $this->patient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => $payer, 'payer_verification' => 'verified'])->assertSessionHasNoErrors();

        return $this->completeTriage(Visit::where('patient_id', $p->id)->latest('created_at')->firstOrFail());
    }

    private function out(array $over = []): array
    {
        return ['referral' => $over + ['kind' => 'keluar', 'facility_id' => $this->rsud->id, 'specialty' => 'penyakit_dalam', 'dx' => 'R51 · Sakit kepala',
            'reason' => 'Perlu evaluasi spesialis', 'findings' => 'TD 160/100', 'therapy' => 'Paracetamol', 'urgency' => 'elektif']];
    }

    private function finalize(Visit $v, array $extra = [])
    {
        $doctor = User::where('role', 'doctor')->first();
        $this->actingAs($doctor)->get("/emr/visits/{$v->id}");

        return $this->actingAs($doctor)->put("/emr/visits/{$v->id}/finalize", $extra + ['subjective' => 'pusing', 'objective' => 'TD 160/100', 'assessment' => 'Hipertensi', 'plan' => 'Rujuk',
            'dx_primary' => 'R51 · Sakit kepala', 'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-UMUM')->value('id'), 'qty' => 1]]]);
    }

    private function pay(Visit $v): Invoice
    {
        $this->asRole('cashier')->post('/billing/shift/open', ['opening_cash' => 100000]);
        $inv = Invoice::where('visit_id', $v->id)->firstOrFail();
        $this->asRole('cashier')->post("/billing/invoices/{$inv->id}/accept", ['rows' => [['payer_type' => 'pasien', 'method' => 'tunai', 'amount' => $inv->remaining, 'cash_received' => $inv->remaining]]])->assertSessionHasNoErrors();

        return $inv->fresh();
    }

    private function handOver(Referral $r, array $over = [])
    {
        return $this->asRole('registration')->post("/referrals/{$r->id}/handover", $over + ['ticket' => $r->visit->queue_code, 'birth_date' => '1992-03-04', 'picker' => 'pasien']);
    }

    private function ready(): Referral
    {
        $v = $this->visit();
        $this->finalize($v, $this->out())->assertSessionHasNoErrors();
        $this->pay($v);

        return Referral::where('visit_id', $v->id)->firstOrFail();
    }

    public function test_rju01_umum_to_handed(): void
    {
        $v = $this->visit();
        $this->finalize($v, $this->out())->assertSessionHasNoErrors();
        $r = Referral::firstOrFail();
        $this->assertSame('awaiting_payment', $r->status);
        $inv = Invoice::where('visit_id', $v->id)->first();
        $this->assertTrue($inv->items()->where('code', 'ADM-RUJUK')->exists());
        $this->pay($v);
        $this->assertSame('ready', $r->fresh()->status);
        $this->handOver($r)->assertRedirect("/referrals/{$r->id}/print");
        $this->assertSame('handed', $r->fresh()->status);
        $this->asRole('registration')->get("/referrals/{$r->id}/print")->assertOk()->assertSee('SURAT RUJUKAN')->assertSee('RSUD Kota')
            ->assertSee(route('referrals.verify', $r->verify_token))->assertDontSee('SALINAN');
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $r->id, 'action' => 'referral_printed_original']);
    }

    public function test_rju02_bpjs_with_number_fully_covered(): void
    {
        $v = $this->visit(null, 'bpjs');
        $ins = Entity::for('insurers')->newQuery()->create(['name' => 'BPJS Kesehatan', 'type' => 'bpjs', 'is_active' => true]);
        Entity::for('coverage_rules')->newQuery()->create(['scope' => 'layanan', 'item_code' => '*', 'insurer_id' => $ins->id, 'cover_percent' => 100, 'is_active' => true]);
        $v->patient->payers()->create(['type' => 'bpjs', 'provider_name' => 'BPJS Kesehatan', 'policy_no' => '0001', 'is_active' => true, 'priority' => 1]);
        $this->finalize($v, $this->out())->assertSessionHasNoErrors();
        $r = Referral::firstOrFail();
        $this->assertSame('awaiting_bpjs', $r->status);
        $this->asRole('registration')->post("/referrals/{$r->id}/bpjs", ['bpjs_no' => '0101R0011225B000123'])->assertSessionHasNoErrors();
        $this->assertSame('ready', $r->fresh()->status); // ditanggung penuh: langsung Siap diambil
        $this->handOver($r->fresh())->assertSessionHasNoErrors();
        $this->asRole('registration')->get("/referrals/{$r->id}/print")->assertSee('0101R0011225B000123');
    }

    public function test_rju03_bpjs_without_number_blocked(): void
    {
        $v = $this->visit(null, 'bpjs');
        $this->finalize($v, $this->out())->assertSessionHasNoErrors();
        $r = Referral::firstOrFail();
        $this->handOver($r)->assertSessionHasErrors(['handover' => 'Nomor rujukan BPJS belum ada. Surat belum bisa diserahkan.']);
        $this->asRole('registration')->post("/referrals/{$r->id}/bpjs", ['bpjs_no' => 'X123']);
        $this->pay($v);
        $this->assertSame('ready', $r->fresh()->status);
    }

    public function test_rju04_required_fields(): void
    {
        $v = $this->visit();
        $this->finalize($v, $this->out(['urgency' => '']))->assertSessionHasErrors(['referral.urgency' => 'Pilih tingkat kegawatan.']);
        $this->finalize($v, $this->out(['facility_id' => '', 'specialty' => '', 'dx' => '', 'reason' => '', 'findings' => '', 'therapy' => '']))->assertSessionHasErrors([
            'referral.facility_id' => 'Pilih faskes tujuan rujukan.', 'referral.specialty' => 'Pilih poli atau spesialis tujuan.', 'referral.dx' => 'Pilih diagnosa ICD-10 untuk rujukan.',
            'referral.reason' => 'Isi alasan rujuk.', 'referral.findings' => 'Isi hasil pemeriksaan.', 'referral.therapy' => 'Isi terapi yang sudah diberikan, atau tulis "Belum ada terapi".']);
        $this->assertSame('draft', $v->fresh()->consultation->status);
        $this->assertSame(0, Referral::count());
    }

    public function test_rju05_not_paid_blocked(): void
    {
        $v = $this->visit();
        $this->finalize($v, $this->out());
        $r = Referral::firstOrFail();
        $this->handOver($r)->assertSessionHasErrors(['handover' => 'Tagihan belum lunas. Arahkan pasien ke kasir dulu.']);
        $this->assertSame('awaiting_payment', $r->fresh()->status);
    }

    public function test_rju06_family_pickup_logged(): void
    {
        $r = $this->ready();
        $this->handOver($r, ['picker' => 'keluarga'])->assertSessionHasErrors(['picker_name' => 'Isi nama dan hubungan pengambil dengan pasien.']);
        $this->handOver($r, ['picker' => 'keluarga', 'picker_name' => 'Rina', 'picker_relation' => 'kakak'])->assertSessionHasNoErrors();
        $this->assertSame(['Rina', 'kakak'], [$r->fresh()->pickups[0]['name'], $r->fresh()->pickups[0]['relation']]);
        $log = DB::table('audit_logs')->where('entity_id', $r->id)->where('action', 'referral_printed_original')->first();
        $this->assertStringContainsString('Rina', $log->changes);
    }

    public function test_rju07_wrong_person_blocked(): void
    {
        $r = $this->ready();
        $this->handOver($r, ['birth_date' => '1990-01-01'])->assertSessionHasErrors(['birth_date' => 'Tanggal lahir tidak cocok. Surat tidak bisa diserahkan.']);
        $this->handOver($r, ['ticket' => 'U999'])->assertSessionHasErrors(['ticket' => 'Nomor tiket tidak cocok dengan rujukan ini.']);
        $this->assertSame('ready', $r->fresh()->status);
    }

    public function test_rju08_still_ready_next_day(): void
    {
        $r = $this->ready();
        $this->travelTo(now()->addDay());
        $this->asRole('registration')->get('/referrals')->assertSee('Bayu Saputra')->assertSee('Serahkan &amp; Cetak', false);
    }

    public function test_rju09_copies_numbered_and_logged(): void
    {
        $r = $this->ready();
        $this->handOver($r);
        $this->asRole('registration')->post("/referrals/{$r->id}/copy")->assertRedirect("/referrals/{$r->id}/print?copy=1");
        $this->asRole('registration')->post("/referrals/{$r->id}/copy")->assertRedirect("/referrals/{$r->id}/print?copy=2");
        $this->asRole('registration')->get("/referrals/{$r->id}/print?copy=2")->assertSee('SALINAN ke-2');
        $this->assertSame(2, DB::table('audit_logs')->where('entity_id', $r->id)->where('action', 'referral_printed_copy')->count());
        $this->handOver($r->fresh())->assertStatus(409); // surat asli tidak dicetak dua kali
    }

    public function test_rju10_revision_after_handed(): void
    {
        $r = $this->ready();
        $this->handOver($r);
        $doctor = User::find($r->doctor_id);
        $this->actingAs($doctor)->post("/emr/visits/{$r->visit_id}/addendum", ['text' => 'Poli tujuan salah', 'referral_fix' => ['specialty' => 'jantung']])->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame(['needs_revision', 1, 'jantung'], [$r->status, $r->revision, $r->specialty]);
        $this->assertSame('penyakit_dalam', $r->history[0]['specialty']);
        $this->handOver($r)->assertSessionHasNoErrors();
        $this->assertSame('handed_revision', $r->fresh()->status);
        $this->asRole('registration')->get("/referrals/{$r->id}/print")->assertSee('REVISI ke-1')->assertSee('Jantung');
        $this->get("/v/rujukan/{$r->verify_token}")->assertSee('Revisi ke-1')->assertSee('tidak berlaku');
    }

    public function test_rju11_igd_referral_not_in_registration_list(): void
    {
        $this->scheduleDoctor(User::where('role', 'doctor')->first(), 'igd');
        $this->asRole('nurse')->post('/igd/daftar', ['identity_known' => '1', 'name' => 'Sari', 'birth_date' => '1990-01-01', 'sex' => 'P', 'arrival_mode' => 'sendiri', 'complaint' => 'Nyeri dada']);
        $c = ErCase::firstOrFail();
        $this->asRole('nurse')->post("/igd/{$c->id}/triase", ['category' => 'kuning', 'complaint' => 'Nyeri dada', 'vitals' => ['td' => '120/80']]);
        $doctor = User::where('role', 'doctor')->first();
        $this->actingAs($doctor)->post("/igd/{$c->id}/tangani");
        $this->actingAs($doctor)->get("/emr/visits/{$c->visit_id}");
        $this->actingAs($doctor)->put("/emr/visits/{$c->visit_id}/finalize", ['subjective' => 'Nyeri', 'objective' => 'Stabil', 'assessment' => 'Angina', 'plan' => 'Rujuk', 'dx_primary' => 'I20.9 · Angina',
            'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-IGD')->value('id'), 'qty' => 1]], 'disposition' => 'dirujuk', 'dispo' => ['hospital' => 'RSUD Kota', 'reason' => 'Butuh kateterisasi']])->assertSessionHasNoErrors();
        $this->assertSame(0, Referral::count());
        $this->asRole('registration')->get('/referrals')->assertDontSee('Sari');
    }

    public function test_rju12_history_shows_referral(): void
    {
        $r = $this->ready();
        $this->handOver($r);
        $this->asRole('doctor')->get("/emr/records/patients/{$r->patient_id}")->assertSee('Dirujuk');
        $this->asRole('doctor')->get("/emr/records/visits/{$r->visit_id}")->assertSee('Dirujuk ke RSUD Kota')->assertSee('Penyakit Dalam')->assertSee('Elektif')->assertSee('Diserahkan');
    }

    public function test_rju13_internal_referral(): void
    {
        $v = $this->visit();
        $this->finalize($v, ['referral' => ['kind' => 'internal', 'target_poli' => 'gigi', 'internal_reason' => 'Karies']])->assertSessionHasNoErrors();
        $r = Referral::firstOrFail();
        $this->assertSame('ready', $r->status);
        $this->asRole('registration')->post("/referrals/{$r->id}/register")->assertSessionHasNoErrors();
        $new = Visit::where('poli', 'gigi')->firstOrFail();
        $this->assertSame($v->queue_code, $new->queue_code);
        $this->assertSame('registered', $r->fresh()->status);
        $this->assertTrue(\App\Models\QueueEntry::where('visit_id', $new->id)->where('stage', 'triage')->exists());
        $this->assertFalse(Invoice::where('visit_id', $v->id)->first()->items()->where('code', 'ADM-RUJUK')->exists());
    }

    public function test_rju14_back_referral(): void
    {
        Storage::fake('local');
        $p = $this->patient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum', 'is_back_referral' => '1', 'back_referral' => ['facility_id' => $this->rsud->id]])
            ->assertSessionHasErrors(['back_referral.number' => 'Isi nomor surat rujuk balik.', 'back_referral_scan' => 'Unggah scan surat rujuk balik.']);
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum', 'is_back_referral' => '1',
            'back_referral' => ['facility_id' => $this->rsud->id, 'number' => 'RB/123', 'date' => '2026-12-01'], 'back_referral_scan' => UploadedFile::fake()->create('rb.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
        $v = $this->completeTriage(Visit::where('patient_id', $p->id)->firstOrFail());
        $doctor = User::where('role', 'doctor')->first();
        $this->actingAs($doctor)->get("/emr/visits/{$v->id}")->assertSee('Pasien rujuk balik dari')->assertSee('RSUD Kota')->assertSee('Buka scan surat');
        $this->actingAs($doctor)->get("/visits/{$v->id}/back-referral-scan")->assertOk();
    }

    public function test_rju15_queue_shows_pickup(): void
    {
        $r = $this->ready();
        $this->asRole('registration')->get('/queue')->assertSee('Ambil surat · Pendaftaran');
        $this->asRole('cashier')->get('/billing/invoices/'.Invoice::where('visit_id', $r->visit_id)->value('id'))->assertSee('Ingatkan pasien: ambil surat rujukan di Pendaftaran');
    }
}
