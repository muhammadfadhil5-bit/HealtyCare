<?php

namespace Tests\Feature;

use App\Models\Dispensing;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\QueueEntry;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\LocalTestCase;

/** Spec Rekam Medis: skenario uji RM01–RM18. */
class MedicalRecordSpecTest extends LocalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->outlet->update(['services' => ['rawat_jalan', 'farmasi', 'laboratorium', 'radiologi']]);
        app(\App\Core\Outlet\ModuleResolver::class)->flush();
    }

    private function bayu(array $over = []): Patient
    {
        return $this->makePatient($over + ['name' => 'Bayu Saputra', 'mrn' => 'KP-01-000123', 'birth_date' => '1992-03-04', 'nik' => '3201010101010001']);
    }

    private function visitFor(Patient $p): Visit
    {
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);

        return $this->completeTriage(Visit::where('patient_id', $p->id)->latest('created_at')->firstOrFail());
    }

    /** Kunjungan selesai dengan RME terkunci. */
    private function finished(Patient $p, array $over = [], ?User $doctor = null): Visit
    {
        $v = $this->visitFor($p);
        $doctor ??= User::where('role', 'doctor')->first();
        $this->actingAs($doctor)->get("/emr/visits/{$v->id}");
        $this->actingAs($doctor)->put("/emr/visits/{$v->id}/finalize", $over + ['subjective' => 'pusing', 'objective' => 'TD 120/80', 'assessment' => 'Sakit kepala', 'plan' => 'Analgetik',
            'dx_primary' => 'R51 · Sakit kepala', 'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-UMUM')->value('id'), 'qty' => 1]],
            'prescriptions' => [['drug_name' => 'Paracetamol 500 mg', 'qty' => 10, 'instruction' => '3 x 1']]])->assertSessionHasNoErrors();

        return $v->fresh();
    }

    private function logged(string $action, ?int $userId = null): bool
    {
        return \Illuminate\Support\Facades\DB::table('audit_logs')->where('action', $action)->when($userId, fn ($q) => $q->where('user_id', $userId))->exists();
    }

    public function test_rm01_bayu_history_on_exam_page(): void
    {
        $bayu = $this->bayu();
        $andi = User::where('role', 'doctor')->first();
        $andi->update(['name' => 'dr. Andi']);
        $this->travelTo(now()->subWeek());
        $this->finished($bayu, [], $andi);
        $this->travelBack();

        $v2 = $this->visitFor($bayu);
        $entry = QueueEntry::where('visit_id', $v2->id)->where('stage', 'doctor')->firstOrFail();
        $budi = User::factory()->create(['role' => 'doctor', 'name' => 'dr. Budi', 'outlet_id' => $this->outlet->id]);
        $this->actingAs($budi)->post("/emr/queue/{$entry->id}/call")->assertRedirect("/emr/visits/{$v2->id}");
        $this->actingAs($budi)->get("/emr/visits/{$v2->id}")->assertOk()
            ->assertSee('Riwayat')->assertSee('pusing')->assertSee('R51')->assertSee('Paracetamol')->assertSee('dr. Andi')->assertSee('Lihat semua riwayat');
    }

    public function test_rm02_rm12_search_by_mrn_and_access_logged(): void
    {
        $bayu = $this->bayu();
        $this->finished($bayu);
        $doc = User::where('role', 'doctor')->first();
        $this->actingAs($doc)->get('/emr/records?mrn=KP-01-000123')->assertOk()->assertSee('Bayu Saputra')->assertSee('32010******10001');
        $v = Visit::where('patient_id', $bayu->id)->first();
        $this->get("/emr/records/patients/{$bayu->id}")->assertOk()->assertSee('R51');
        $this->get("/emr/records/visits/{$v->id}")->assertOk()->assertSee('Paracetamol');
        $this->assertTrue($this->logged('emr_history_opened', $doc->id));
        $this->assertTrue($this->logged('emr_visit_opened', $doc->id));
    }

    public function test_rm03_rm04_queue_has_no_continue_and_exam_list_does(): void
    {
        $v = $this->visitFor($this->bayu());
        $entry = QueueEntry::where('visit_id', $v->id)->where('stage', 'doctor')->firstOrFail();
        $this->asRole('doctor')->post("/emr/queue/{$entry->id}/call");
        $this->asRole('doctor')->get("/emr/visits/{$v->id}"); // halaman Pemeriksaan terbuka, lalu dokter pindah menu
        $this->asRole('doctor')->get('/emr')->assertOk()->assertDontSee('Lanjutkan')->assertDontSee("/emr/visits/{$v->id}")->assertSee('Panggil Ulang');
        $this->asRole('doctor')->get('/emr/exams')->assertOk()->assertSee($v->queue_code)->assertSee('Lanjutkan');
    }

    public function test_rm05_substituted_drug_shows_prescribed_and_given(): void
    {
        $v = $this->finished($this->bayu(), ['prescriptions' => [['drug_name' => 'Amoksisilin 500 mg', 'qty' => 10, 'instruction' => '3 x 1']]]);
        Dispensing::where('visit_id', $v->id)->delete();
        Dispensing::create(['outlet_id' => $this->outlet->id, 'visit_id' => $v->id, 'status' => 'dispensed', 'lines' => [[
            'drug_name' => 'Amoksisilin 500 mg', 'item_name' => 'Cefadroxil 500 mg', 'qty' => 10, 'substituted' => true, 'reason' => 'stok kosong']]]);
        $this->asRole('doctor')->get("/emr/records/visits/{$v->id}")->assertSee('Diresepkan: Amoksisilin 500 mg · Diberikan: Cefadroxil 500 mg · Alasan: stok kosong', false);
    }

    private function lab(Visit $v, array $attrs): LabOrder
    {
        return LabOrder::create($attrs + ['outlet_id' => $this->outlet->id, 'visit_id' => $v->id, 'patient_id' => $v->patient_id, 'test_id' => 'x', 'test_name' => 'Hemoglobin', 'unit' => 'g/dL', 'is_active' => true]);
    }

    public function test_rm06_corrected_lab_shows_latest_with_marker(): void
    {
        $v = $this->finished($this->bayu());
        $this->lab($v, ['status' => 'validated', 'result_value' => '13,5', 'corrected' => true, 'versions' => [['value' => '12,5', 'reason' => 'salah ketik']]]);
        $this->asRole('doctor')->get("/emr/records/visits/{$v->id}")->assertSee('13,5 g/dL')->assertSee('Dikoreksi')->assertSee('Lihat versi sebelumnya');
    }

    public function test_rm07_unvalidated_lab_shows_waiting_without_value(): void
    {
        $v = $this->finished($this->bayu());
        $this->lab($v, ['status' => 'resulted', 'result_value' => '9,1']);
        $this->asRole('doctor')->get("/emr/records/visits/{$v->id}")->assertSee('Menunggu validasi')->assertDontSee('9,1');
    }

    public function test_rm08_referral_flag_and_detail(): void
    {
        $bayu = $this->bayu();
        $v = $this->finished($bayu, ['referral' => ['to' => 'RSUD Kota', 'poli' => 'Poli Penyakit Dalam']]);
        $this->asRole('doctor')->get("/emr/records/patients/{$bayu->id}")->assertSee('Dirujuk');
        $this->asRole('doctor')->get("/emr/records/visits/{$v->id}")->assertSee('Dirujuk ke RSUD Kota')->assertSee('Poli Penyakit Dalam');
    }

    public function test_rm09_similar_names_require_birth_date(): void
    {
        $this->bayu();
        $this->bayu(['mrn' => 'KP-01-000124', 'birth_date' => '2001-07-08', 'nik' => '3201010101010002']);
        $this->asRole('doctor')->get('/emr/records?name=Bayu')->assertSee('Isi tanggal lahir juga, atau cari pakai No. RM, NIK, atau No. BPJS.')->assertDontSee('KP-01-000123');
        $this->asRole('doctor')->get('/emr/records?name=Bayu&dob=2001-07-08')->assertSee('KP-01-000124')->assertDontSee('KP-01-000123');
        $this->asRole('doctor')->get('/emr/records?nik=123')->assertSee('NIK harus 16 digit.');
        $this->asRole('doctor')->get('/emr/records?mrn=TIDAK-ADA')->assertSee('Pasien tidak ditemukan. Periksa kembali nomor atau tanggal lahir.');
    }

    public function test_rm10_rm11_cross_branch_needs_consent(): void
    {
        $bayu = $this->bayu();
        $this->asRole('doctor')->get("/emr/records/patients/{$bayu->id}")->assertSee('Riwayat cabang lain: tidak diizinkan')->assertDontSee('Tampilkan riwayat cabang lain');
        $this->asRole('doctor')->post("/emr/records/patients/{$bayu->id}/cross-branch")->assertForbidden();
        $this->assertTrue($this->logged('emr_access_denied'));

        $bayu->update(['share_history' => true]);
        $this->asRole('doctor')->get("/emr/records/patients/{$bayu->id}")->assertSee('Riwayat cabang lain: diizinkan')->assertSee('Tampilkan riwayat cabang lain');
        $this->asRole('doctor')->post("/emr/records/patients/{$bayu->id}/cross-branch")->assertRedirect();
        $this->assertTrue($this->logged('emr_cross_branch_opened'));
    }

    public function test_rm13_other_roles_are_denied_and_logged(): void
    {
        $bayu = $this->bayu();
        foreach (['cashier', 'pharmacist', 'nurse'] as $role) {
            $u = User::where('role', $role)->first();
            $this->actingAs($u)->get("/emr/records/patients/{$bayu->id}")->assertForbidden();
            $this->assertTrue($this->logged('emr_access_denied', $u->id));
        }
    }

    public function test_rm14_nurse_sees_summary_only(): void
    {
        $bayu = $this->bayu(['allergies' => 'Amoksisilin']);
        $this->finished($bayu);
        $this->travel(1)->days();
        $this->asRole('registration')->post("/patients/{$bayu->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $v2 = Visit::where('patient_id', $bayu->id)->latest('created_at')->first();
        $entry = QueueEntry::where('visit_id', $v2->id)->where('stage', 'triage')->firstOrFail();
        $this->asRole('nurse')->post("/triage/{$entry->id}/call", ['room' => config('erp.triage_rooms')[0]]);
        $this->asRole('nurse')->post("/triage/{$entry->id}/start");
        $this->asRole('nurse')->get("/triage/{$entry->id}")->assertSee('Ringkasan riwayat')->assertSee('Amoksisilin')->assertSee('R51')->assertSee('Paracetamol 500 mg 3 x 1')
            ->assertDontSee('/emr/records');
    }

    public function test_rm15_addendum_button_only_for_examining_doctor_same_day(): void
    {
        $v = $this->finished($this->bayu());
        $this->asRole('doctor')->get("/emr/records/visits/{$v->id}")->assertSee('Tambah Catatan');
        $budi = User::factory()->create(['role' => 'doctor', 'outlet_id' => $this->outlet->id]);
        $this->actingAs($budi)->get("/emr/records/visits/{$v->id}")->assertOk()->assertDontSee('Tambah Catatan');
        $this->travel(1)->days();
        $this->asRole('doctor')->get("/emr/records/visits/{$v->id}")->assertDontSee('Tambah Catatan');
        $this->asRole('doctor')->post("/emr/visits/{$v->id}/addendum", ['text' => 'Telat'])->assertSessionHasErrors('addendum');
    }

    public function test_rm16_registration_prints_resume_with_purpose(): void
    {
        $v = $this->finished($this->bayu());
        $this->asRole('registration')->post("/emr/records/visits/{$v->id}/resume")->assertSessionHasErrors(['purpose' => 'Pilih keperluan cetak resume.']);
        $this->asRole('registration')->post("/emr/records/visits/{$v->id}/resume", ['purpose' => 'asuransi'])->assertOk()->assertSee('Resume Medis')->assertSee('R51');
        $this->assertTrue(\Illuminate\Support\Facades\DB::table('audit_logs')->where('action', 'emr_resume_printed')->where('changes', 'like', '%Asuransi%')->exists());
        $this->asRole('registration')->get("/emr/records/patients/{$v->patient_id}")->assertForbidden(); // tidak membuka riwayat di layar
    }

    public function test_rm17_waiting_reading_only_for_referring_doctor(): void
    {
        $v = $this->finished($this->bayu());
        $doc = User::where('role', 'doctor')->first();
        \App\Models\RadOrder::create(['outlet_id' => $this->outlet->id, 'visit_id' => $v->id, 'patient_id' => $v->patient_id, 'exam_id' => 'x', 'exam_name' => 'Rontgen Thorax PA',
            'doctor_id' => $doc->id, 'status' => 'awaiting_reading', 'ready_at' => now(), 'is_active' => true]);
        $this->actingAs($doc)->get('/emr/records')->assertSee('Rontgen Thorax PA')->assertSee('Baca');
        $budi = User::factory()->create(['role' => 'doctor', 'outlet_id' => $this->outlet->id]);
        $this->actingAs($budi)->get('/emr/records')->assertDontSee('Rontgen Thorax PA')->assertSee('Tidak ada gambar yang menunggu dibaca.');
    }

    public function test_rm18_old_paper_record_document(): void
    {
        Storage::fake('local');
        $bayu = $this->bayu();
        $this->asRole('registration')->post("/emr/records/patients/{$bayu->id}/documents", ['category' => 'rekam_medis_lama', 'file' => UploadedFile::fake()->create('rm-kertas.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->asRole('doctor')->get("/emr/records/patients/{$bayu->id}")->assertSee('rm-kertas.pdf')->assertSee('Rekam medis lama')->assertSee('Registration Demo');
    }
}
