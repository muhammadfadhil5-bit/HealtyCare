<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Tests\LocalTestCase;

/** Spec Halaman Dokter: skenario uji D01–D17. */
class DoctorPageSpecTest extends LocalTestCase
{
    private function readyVisit(array $patient = [], string $payer = 'umum'): Visit
    {
        $p = $this->makePatient($patient);
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => $payer]);

        return $this->completeTriage(Visit::where('patient_id', $p->id)->firstOrFail());
    }

    private function full(Visit $v, array $over = []): array
    {
        return $over + ['subjective' => 'Batuk', 'objective' => 'Faring hiperemis', 'assessment' => 'ISPA', 'plan' => 'Obat simtomatik',
            'dx_primary' => 'J06.9 · ISPA', 'procedures' => [['tariff_id' => Tariff::where('code', 'KONS-UMUM')->value('id'), 'qty' => 1]],
            'prescriptions' => [['drug_name' => 'Paracetamol 500 mg', 'qty' => 10, 'instruction' => '3 x 1 sesudah makan']]];
    }

    public function test_d01_normal_exam_locks_rme_and_routes_to_cashier_pharmacy(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertOk()->assertSee('RME Draf')->assertSee('Tidak ada alergi tercatat');
        $c = $v->fresh()->consultation;
        $this->assertSame(User::where('role', 'doctor')->value('id'), $c->procedures[0]['performer_id']); // konsultasi tercatat otomatis

        $this->asRole('doctor')->put("/emr/visits/{$v->id}/finalize", $this->full($v))->assertRedirect('/emr')->assertSessionHas('status', fn ($s) => str_contains($s, 'Kasir & farmasi'));
        $v->refresh();
        $this->assertSame('final', $v->consultation->status);
        $this->assertSame('cashier_pharmacy', $v->destination);
        $items = Invoice::where('visit_id', $v->id)->firstOrFail()->items;
        $this->assertCount(1, $items->where('description', 'Konsultasi Dokter Umum')); // tidak dobel dengan konsultasi otomatis
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $v->id, 'action' => 'emr_opened']);
    }

    public function test_d02_allergic_drug_is_rejected(): void
    {
        $v = $this->readyVisit(['allergies' => 'Amoksisilin']);
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('Alergi: Amoksisilin');
        $this->asRole('doctor')->put("/emr/visits/{$v->id}", ['prescriptions' => [['drug_name' => 'Amoksisilin 500 mg', 'qty' => 10, 'instruction' => '3 x 1']]])
            ->assertSessionHasErrors(['prescriptions.0.drug_name' => 'Pasien alergi terhadap Amoksisilin. Obat Amoksisilin 500 mg tidak bisa diresepkan. Pilih obat lain.']);
        $this->assertEmpty($v->fresh()->consultation->prescriptions);
    }

    public function test_d03_d04_d05_required_fields_all_reported_together(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}");
        $this->asRole('doctor')->put("/emr/visits/{$v->id}/finalize", ['dx_primary' => '', 'procedures' => []])->assertSessionHasErrors([
            'diagnoses' => 'Tambahkan minimal satu diagnosa ICD-10 sebelum menyelesaikan pemeriksaan.',
            'assessment' => 'Isi bagian Asesmen sebelum menyelesaikan pemeriksaan.',
            'plan' => 'Isi bagian Plan sebelum menyelesaikan pemeriksaan.',
            'procedures' => 'Tambahkan minimal satu tindakan, misalnya konsultasi, sebelum menyelesaikan pemeriksaan.',
        ]);
        $this->assertSame('draft', $v->fresh()->consultation->status);
        $this->assertSame('in_exam', $v->fresh()->status);
    }

    public function test_d06_performer_cannot_be_changed(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}");
        $this->asRole('doctor')->put("/emr/visits/{$v->id}", ['procedures' => [['tariff_id' => Tariff::where('code', 'TND-NEBUL')->value('id'), 'qty' => 1, 'performer_id' => 999]]]);
        $this->assertSame(User::where('role', 'doctor')->value('id'), $v->fresh()->consultation->procedures[0]['performer_id']);
    }

    public function test_d07_d08_destination_follows_payer_when_lab_ordered(): void
    {
        $lab = \App\Models\Entity::for('lab_tests')->newQuery()->create(['outlet_id' => $this->outlet->id, 'code' => 'LAB-GDS', 'name' => 'Gula Darah Sewaktu', 'price' => 25000, 'is_active' => true]);
        $ins = \App\Models\Entity::for('insurers')->newQuery()->create(['name' => 'BPJS Kesehatan', 'type' => 'bpjs', 'is_active' => true]);
        \App\Models\Entity::for('coverage_rules')->newQuery()->create(['insurer_id' => $ins->id, 'scope' => 'tindakan', 'item_code' => '*', 'cover_percent' => 100, 'is_active' => true]);
        foreach (['umum' => 'cashier_lab', 'bpjs' => 'lab'] as $payer => $dest) {
            $v = $this->readyVisit(['mrn' => 'KP-01-'.$payer]);
            $v->update(['payer_type' => $payer]); // penjamin sudah terverifikasi
            if ($payer === 'bpjs') {
                $v->patient->payers()->create(['type' => 'bpjs', 'provider_name' => 'BPJS Kesehatan', 'policy_no' => '000111', 'is_active' => true]);
            }
            $this->asRole('doctor')->get("/emr/visits/{$v->id}");
            $this->asRole('doctor')->put("/emr/visits/{$v->id}/finalize", $this->full($v));
            $c = $v->fresh()->consultation;
            $this->assertSame($dest, \App\Modules\Emr\Http\ConsultationController::destination($v->fresh(), $c->fill(['orders' => ['lab' => [$lab->id], 'rad' => []]])));
        }
    }

    public function test_d10_d11_d12_addendum_rules(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}");
        $this->asRole('doctor')->put("/emr/visits/{$v->id}/finalize", $this->full($v));

        $this->asRole('doctor')->post("/emr/visits/{$v->id}/addendum", ['text' => ''])->assertSessionHasErrors(['addendum' => 'Isi catatan tambahan sebelum menyimpan.']);
        $this->asRole('doctor')->post("/emr/visits/{$v->id}/addendum", ['text' => 'Koreksi dosis: 3x1'])->assertSessionHasNoErrors();
        $c = $v->fresh()->consultation;
        $this->assertSame('Koreksi dosis: 3x1', $c->addenda[0]['text']);
        $this->assertSame('ISPA', $c->assessment); // isi asli tetap
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('Koreksi dosis: 3x1')->assertSee('RME Terkunci');

        $this->travel(1)->days();
        $this->asRole('doctor')->post("/emr/visits/{$v->id}/addendum", ['text' => 'Telat'])
            ->assertSessionHasErrors(['addendum' => 'Catatan tambahan hanya bisa dibuat sampai jam tutup outlet pada hari pemeriksaan.']);
    }

    public function test_d16_other_doctor_is_denied_and_logged(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}");
        $other = User::where('role', 'doctor')->firstOrFail()->replicate();
        $other->fill(['email' => 'dokter.lain@test.local', 'name' => 'dr. Budi', 'sync_uuid' => (string) \Illuminate\Support\Str::uuid()] + (array_key_exists('username', $other->getAttributes()) ? ['username' => 'dokter.lain'] : []))->save();
        $this->actingAs($other)->get("/emr/visits/{$v->id}")->assertForbidden();
        $this->actingAs($other)->post("/emr/visits/{$v->id}/addendum", ['text' => 'x'])->assertForbidden();
        $this->assertTrue(DB::table('audit_logs')->where('entity_id', $v->id)->where('action', 'emr_access_denied')->where('user_id', $other->id)->exists());
    }

    public function test_d17_locked_rme_rejected_on_server(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}");
        $this->asRole('doctor')->put("/emr/visits/{$v->id}/finalize", $this->full($v));
        $this->asRole('doctor')->put("/emr/visits/{$v->id}", ['assessment' => 'Ubah'])->assertStatus(409);
        $this->assertSame('ISPA', $v->fresh()->consultation->assessment);
    }

    public function test_autosave_returns_saved_time_and_queue_filter(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}");
        $this->asRole('doctor')->putJson("/emr/visits/{$v->id}", ['subjective' => 'Batuk 3 hari'])->assertOk()->assertJsonStructure(['saved_at']);
        $this->asRole('doctor')->get('/emr/exams')->assertSee($v->queue_code)->assertSee('Lanjutkan');
    }

    public function test_prescription_form_rules(): void
    {
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertOk()->assertSee('Obat jadi')->assertSee('Racikan')->assertSee('+ Tambah')->assertSee('Belum ada obat di resep.');
        $this->asRole('doctor')->put("/emr/visits/{$v->id}", ['prescriptions' => [
            ['drug_name' => 'Paracetamol 500 mg', 'qty' => 0, 'instruction' => ''],
            ['drug_name' => 'paracetamol 500 mg', 'qty' => 5, 'instruction' => '3 x 1'],
        ]])->assertSessionHasErrors(['prescriptions.0.qty', 'prescriptions.0.instruction', 'prescriptions.1.drug_name']);
        $this->asRole('doctor')->put("/emr/visits/{$v->id}", ['prescriptions' => [['drug_name' => 'Paracetamol 500 mg', 'item_id' => 'x1', 'qty' => 10, 'unit' => 'Tablet', 'instruction' => '3 x 1 sesudah makan']]])->assertSessionHasNoErrors();
        $this->assertSame('3 x 1 sesudah makan', $v->fresh()->consultation->prescriptions[0]['instruction']);
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('3 x 1 sesudah makan');
    }

    public function test_d09_lab_result_shows_in_history_on_new_visit(): void
    {
        $this->outlet->update(['services' => ['rawat_jalan', 'farmasi', 'laboratorium', 'radiologi']]);
        app(\App\Core\Outlet\ModuleResolver::class)->flush();
        $lab = \App\Models\Entity::for('lab_tests')->newQuery()->create(['outlet_id' => $this->outlet->id, 'code' => 'LAB-GDS', 'name' => 'Gula Darah Sewaktu', 'price' => 25000, 'is_active' => true]);
        $v = $this->readyVisit();
        $this->asRole('doctor')->get("/emr/visits/{$v->id}")->assertSee('Order penunjang')->assertSee('Gula Darah Sewaktu');
        $this->asRole('doctor')->put("/emr/visits/{$v->id}/finalize", $this->full($v, ['orders' => ['lab' => [$lab->id]]]))->assertRedirect('/emr');
        $this->assertSame('cashier_lab', $v->fresh()->destination);
        \App\Models\Entity::for('lab_orders')->newQuery()->where('visit_id', $v->id)->update(['status' => 'validated', 'result_value' => '182', 'unit' => 'mg/dL']);

        $this->travel(1)->days();
        $this->asRole('registration')->post("/patients/{$v->patient_id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $v2 = $this->completeTriage(Visit::where('patient_id', $v->patient_id)->where('id', '!=', $v->id)->firstOrFail());
        $this->assertNotSame($v->queue_code.$v->visit_date, $v2->queue_code.$v2->visit_date);
        $this->asRole('doctor')->get("/emr/visits/{$v2->id}")->assertSee('Lab Gula Darah Sewaktu: 182 mg/dL');
    }
}
