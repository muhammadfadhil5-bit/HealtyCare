<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\Patient;
use App\Models\QueueEntry;
use App\Models\Visit;
use App\Modules\BookingDesk\Http\DeskController;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\LocalTestCase;

/** Skenario uji dari "Spec Alur Booking sampai Pasien Dipanggil ke Triase" (bagian 9). */
class BookingTriageFlowTest extends LocalTestCase
{
    private function booking(array $over = []): Booking
    {
        static $n = 0;
        $n++;

        return Booking::create($over + [
            'outlet_id' => $this->outlet->id, 'booking_code' => 'BK-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT),
            'patient_name' => 'Budi Santoso', 'phone' => '0812', 'visit_date' => today(), 'service' => 'umum', 'poli' => 'umum',
            'identity_type' => 'NIK', 'identity_number' => '32010101019000'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'birth_date' => '1990-01-01', 'sex' => 'L', 'status' => 'diterima', 'doctor_name' => 'dr. Andi',
        ]);
    }

    private function registerBooking(Booking $booking, array $over = []): \Illuminate\Testing\TestResponse
    {
        return $this->asRole('registration')->post("/booking-desk/{$booking->id}/register", $over + [
            'patient_name' => $booking->patient_name, 'identity_type' => 'NIK', 'identity_number' => $booking->identity_number,
            'birth_date' => '1990-01-01', 'sex' => 'L', 'poli' => 'umum', 'payer_type' => 'umum', 'patient_action' => 'new',
        ]);
    }

    private function walkIn(Patient $patient, array $over = []): Visit
    {
        $this->asRole('registration')->post("/patients/{$patient->id}/visits", $over + ['poli' => 'umum', 'payer_type' => 'umum'])->assertRedirect();

        return Visit::where('patient_id', $patient->id)->latest('created_at')->firstOrFail();
    }

    private function triageOrder(): array
    {
        return QueueEntry::where('stage', 'triage')->whereIn('status', QueueEntry::ACTIVE)->orderBy('position')->pluck('queue_code')->all();
    }

    private function entry(Visit $visit, string $stage = 'triage'): QueueEntry
    {
        return QueueEntry::where('visit_id', $visit->id)->where('stage', $stage)->latest('created_at')->firstOrFail();
    }

    public function test_u01_booking_normal_check_in_and_make_visit(): void
    {
        $other = $this->walkIn($this->makePatient(['name' => 'Lain']));
        $booking = $this->booking();

        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in")->assertRedirect("/booking-desk/{$booking->id}/register");
        $this->assertSame('hadir', $booking->fresh()->status);
        $this->asRole('registration')->get("/booking-desk/{$booking->id}/register")->assertOk()->assertSee('Cek Kepesertaan')->assertSee('Jadikan Kunjungan');

        $this->registerBooking($booking)->assertSessionHas('print_ticket', true);
        $visit = Visit::findOrFail($booking->fresh()->visit_id);
        $this->assertSame('hadir', $booking->fresh()->status);
        $this->assertSame('triage_waiting', $visit->status);
        $this->assertSame([$other->queue_code, $visit->queue_code], $this->triageOrder(), 'Pasien masuk di posisi terakhir Antrian Triase');

        $this->get("/visits/{$visit->id}/ticket")->assertOk()->assertSee($visit->queue_code)->assertSee('Budi S.')->assertDontSee('Cetak ulang');
    }

    public function test_u02_walk_in_existing_patient_uses_walk_in_quota(): void
    {
        Entity::for('doctor_schedules')->newQuery()->create(['outlet_id' => $this->outlet->id, 'doctor_name' => 'dr. Andi', 'poli' => 'umum', 'weekday' => (string) today()->dayOfWeekIso, 'start_time' => '08:00', 'end_time' => '12:00', 'quota_walkin' => 1, 'quota_online' => 5, 'is_active' => true]);
        $visit = $this->walkIn($this->makePatient());

        $this->assertSame('triage_waiting', $visit->status);
        $this->assertNull($visit->booking);
        $this->assertSame(1, QueueEntry::where('visit_id', $visit->id)->where('stage', 'triage')->where('status', 'waiting')->count());

        // Kuota walk-in (1) sudah terpakai → peringatan, kunjungan tetap dibuat. [asumsi spec]
        $this->asRole('registration')->post('/patients/'.$this->makePatient(['name' => 'Kedua'])->id.'/visits', ['poli' => 'umum', 'payer_type' => 'umum'])
            ->assertSessionHas('warning');
        $this->assertSame(2, Visit::count());
    }

    public function test_u03_new_patient_gets_mrn_and_goes_to_outbox(): void
    {
        $booking = $this->booking();
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in");
        $this->registerBooking($booking)->assertRedirect();

        $patient = Patient::where('nik', $booking->identity_number)->firstOrFail();
        $this->assertStringStartsWith('KP-01-', $patient->mrn);
        $this->assertDatabaseHas('sync_outbox', ['entity' => 'patients', 'entity_id' => $patient->id]);
        $this->assertNotNull($booking->fresh()->visit_id);
    }

    public function test_u04_new_patient_with_existing_nik_is_rejected(): void
    {
        $existing = $this->makePatient(['nik' => '3201010101900077', 'name' => 'Budi Lama']);
        $booking = $this->booking(['identity_number' => '3201010101900077']);
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in");

        $this->registerBooking($booking)->assertSessionHasErrors('patient_action')->assertSessionHas('existing_patient_id', $existing->id);
        $this->assertSame(1, Patient::where('nik', '3201010101900077')->count());
        $this->assertNull($booking->fresh()->visit_id);
    }

    public function test_u05_bpjs_offline_creates_visit_as_umum_then_switch_payer(): void
    {
        $this->asRole('registration')->postJson('/payer-check', ['payer_type' => 'bpjs'])->assertOk()->assertJson(['status' => 'pending']);

        $visit = $this->walkIn($this->makePatient(), ['payer_type' => 'bpjs', 'payer_verification' => 'pending']);
        $this->assertSame('umum', $visit->payer_type);
        $this->assertSame('bpjs', $visit->payer_requested);
        $this->assertSame('pending', $visit->payer_status);

        $this->post("/visits/{$visit->id}/switch-payer")->assertStatus(409);   // belum terverifikasi
        $this->post("/visits/{$visit->id}/payer-verification", ['result' => 'verified'])->assertRedirect();
        $this->post("/visits/{$visit->id}/switch-payer")->assertRedirect();
        $visit->refresh();
        $this->assertSame('bpjs', $visit->payer_type);
        $this->assertNull($visit->payer_requested);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'visits', 'entity_id' => $visit->id]);
    }

    public function test_u06_unknown_booking_code_shows_standard_message(): void
    {
        $this->asRole('registration')->get('/booking-desk?q=BK-TIDAK-ADA')->assertOk()
            ->assertSee(DeskController::NOT_FOUND)->assertSee('Pendaftaran Baru');
    }

    public function test_u07_booking_for_another_date_cannot_check_in(): void
    {
        $booking = $this->booking(['visit_date' => today()->addDay()]);
        $this->asRole('registration')->get('/booking-desk?q='.$booking->booking_code)->assertOk()
            ->assertSee(today()->addDay()->translatedFormat('d F Y'));
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in")->assertStatus(409);
        $this->assertSame('diterima', $booking->fresh()->status);
    }

    public function test_u08_booking_for_another_branch_cannot_check_in(): void
    {
        $other = Outlet::create(['code' => 'KP-02', 'name' => 'Klinik Cimahi', 'classification' => 'pratama', 'services' => ['rawat_jalan'], 'status' => 'active', 'activated_at' => now()->addYear()]);
        $booking = $this->booking(['outlet_id' => $other->id]);
        $this->asRole('registration')->get('/booking-desk?q='.$booking->booking_code)->assertOk()->assertSee('Klinik Cimahi');
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in")->assertNotFound();
    }

    public function test_u09_skipped_patient_moves_to_bottom_and_can_be_called_again(): void
    {
        [$a, $b, $c] = collect(['A', 'B', 'C'])->map(fn ($n) => $this->walkIn($this->makePatient(['name' => "Pasien $n"])))->all();
        $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 1']);
        $this->assertSame('called', $this->entry($a)->status);

        $this->asRole('nurse')->post("/triage/{$this->entry($a)->id}/skip")->assertRedirect();
        $this->assertSame([$b->queue_code, $c->queue_code, $a->queue_code], $this->triageOrder());
        $this->assertSame('waiting', $this->entry($a)->status);
        $this->assertSame(1, $this->entry($a)->skip_count);

        // Saat gilirannya tiba lagi, Panggil berhasil.
        foreach ([$b, $c] as $v) {
            $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 1']);
            $this->asRole('nurse')->post("/triage/{$this->entry($v)->id}/start");
            $this->asRole('nurse')->post("/triage/{$this->entry($v)->id}/finish", ['complaint' => 'x']);
        }
        $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 1']);
        $this->assertSame('called', $this->entry($a)->status);
        $this->asRole('nurse')->get('/triage')->assertSee('Dilewati 1×');
    }

    public function test_u10_recall_keeps_position_and_status(): void
    {
        $first = $this->walkIn($this->makePatient(['name' => 'Satu']));
        $this->walkIn($this->makePatient(['name' => 'Dua']));
        $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 1']);
        $before = $this->entry($first);

        $this->asRole('nurse')->post("/triage/{$before->id}/recall")->assertRedirect();
        $after = $this->entry($first);
        $this->assertSame('called', $after->status);
        $this->assertSame($before->position, $after->position);
        $this->assertSame(2, $after->call_count);

        // Layar antrian menerima pengumuman baru (key berubah) supaya suara diulang.
        $this->asRole('registration')->getJson('/queue/screen/data')->assertJsonFragment(['key' => $after->id.':2', 'room' => 'Ruang Triase 1']);
    }

    public function test_u11_ticket_reprint_is_marked(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $this->get("/visits/{$visit->id}")->assertOk()->assertSee('Tiket gagal dicetak. Sebutkan nomor antrian '.$visit->queue_code, false);
        $this->get("/visits/{$visit->id}/ticket")->assertOk()->assertDontSee('Cetak ulang');
        $this->get("/visits/{$visit->id}/ticket")->assertOk()->assertSee('Cetak ulang ke-2');
        $this->assertSame(2, $visit->fresh()->ticket_print_count);
    }

    public function test_u12_check_in_twice_does_not_create_second_visit(): void
    {
        $booking = $this->booking();
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in");
        $this->registerBooking($booking);
        $this->registerBooking($booking);   // tombol ditekan lagi

        $this->assertSame(1, Visit::count());
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in")->assertStatus(409);
        $this->asRole('registration')->get('/booking-desk')->assertSee(route('visits.show', $booking->fresh()->visit_id), false);
    }

    public function test_u13_walk_in_and_booking_are_called_in_registration_order(): void
    {
        Carbon::setTestNow(today()->setTime(8, 10));
        $walkIn = $this->walkIn($this->makePatient(['name' => 'Walk In']));
        Carbon::setTestNow(today()->setTime(8, 12));
        $booking = $this->booking();
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in");
        $this->registerBooking($booking);

        $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 1']);
        $this->assertSame('called', $this->entry($walkIn)->status);
        Carbon::setTestNow();
    }

    public function test_u14_same_number_in_doctor_queue_without_new_ticket(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $this->get("/visits/{$visit->id}/ticket");
        $visit = $this->completeTriage($visit);

        $this->assertSame('registered', $visit->status);
        $doctor = $this->entry($visit, 'doctor');
        $this->assertSame($visit->queue_code, $doctor->queue_code);
        $this->assertSame('waiting', $doctor->status);
        $this->assertSame('done', $this->entry($visit)->status);
        $this->assertSame(1, $visit->ticket_print_count);
        $this->assertSame('120/80', $visit->triage_data['td']);

        // Dokter tidak bisa membuka pasien yang masih triase; setelah triase bisa.
        $other = $this->walkIn($this->makePatient(['name' => 'Belum triase']));
        $this->asRole('doctor')->get("/emr/visits/{$other->id}")->assertStatus(409);
        $this->asRole('doctor')->get("/emr/visits/{$visit->id}")->assertOk();
        $this->assertSame('serving', $this->entry($visit, 'doctor')->status);
    }

    public function test_u15_no_show_after_closing_time_goes_to_outbox(): void
    {
        config(['erp.booking_closing_time' => '21:00']);
        $booking = $this->booking();
        Carbon::setTestNow(today()->setTime(20, 59));
        $this->artisan('erp:expire-bookings')->assertSuccessful();
        $this->assertSame('diterima', $booking->fresh()->status);

        Carbon::setTestNow(today()->setTime(21, 0));
        $this->artisan('erp:expire-bookings')->assertSuccessful();
        $this->assertSame('tidak_hadir', $booking->fresh()->status);
        $this->assertDatabaseHas('sync_outbox', ['entity' => 'bookings', 'entity_id' => $booking->id, 'version' => $booking->fresh()->version]);
        Carbon::setTestNow();
    }

    public function test_u16_check_in_status_syncs_to_cloud_once(): void
    {
        $booking = $this->booking();
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in");
        $row = DB::table('sync_outbox')->where('entity', 'bookings')->where('entity_id', $booking->id)->latest('id')->first();
        $payload = json_decode($row->payload, true);
        $this->assertSame('hadir', $payload['status']);

        // Cloud menerima secara idempoten: kiriman ulang versi yang sama diabaikan.
        DB::table('bookings')->where('id', $booking->id)->update(['status' => 'diterima', 'version' => $row->version - 1]);
        $this->assertTrue(\App\Core\Sync\UpApplier::apply('bookings', $payload, $row->version));
        $this->assertFalse(\App\Core\Sync\UpApplier::apply('bookings', $payload, $row->version));
        $this->assertSame('hadir', DB::table('bookings')->where('id', $booking->id)->value('status'));
    }

    public function test_forbidden_transitions(): void
    {
        // Dipesan → Hadir tidak boleh (booking belum sampai di outlet).
        $pending = $this->booking(['status' => 'dipesan']);
        $this->asRole('registration')->post("/booking-desk/{$pending->id}/check-in")->assertStatus(409);
        // Jadikan Kunjungan tanpa Check-in tidak boleh.
        $this->registerBooking($this->booking())->assertStatus(409);
        // Status akhir tidak bisa diubah lagi.
        $done = $this->booking(['status' => 'tidak_hadir']);
        $this->asRole('registration')->post("/booking-desk/{$done->id}/check-in")->assertStatus(409);
        // Menunggu → Dilayani tanpa Dipanggil tidak boleh.
        $visit = $this->walkIn($this->makePatient());
        $this->asRole('nurse')->post("/triage/{$this->entry($visit)->id}/start")->assertStatus(409);
        // Petugas pendaftaran tidak boleh memanggil triase; perawat tidak boleh membuat kunjungan.
        $this->asRole('registration')->post('/triage/call-next')->assertForbidden();
        $this->asRole('nurse')->post('/patients/'.$this->makePatient(['name' => 'X'])->id.'/visits', ['poli' => 'umum', 'payer_type' => 'umum'])->assertForbidden();
    }

    public function test_visit_done_marks_booking_selesai_and_cancel_closes_queue(): void
    {
        $booking = $this->booking();
        $this->asRole('registration')->post("/booking-desk/{$booking->id}/check-in");
        $this->registerBooking($booking);
        $visit = $this->completeTriage(Visit::findOrFail($booking->fresh()->visit_id));
        $this->asRole('doctor')->get("/emr/visits/{$visit->id}");
        $this->asRole('doctor')->put("/emr/visits/{$visit->id}/finalize", ['assessment' => 'ISPA', 'plan' => 'Obat simtomatik', 'diagnoses' => [['icd10' => 'J06.9', 'name' => 'ISPA']]])->assertRedirect('/emr');
        $this->assertSame('selesai', $booking->fresh()->status);
        $this->assertSame('done', $this->entry($visit, 'doctor')->status);

        $cancelled = $this->walkIn($this->makePatient(['name' => 'Batal']));
        $this->asRole('registration')->post("/visits/{$cancelled->id}/cancel", ['cancel_reason' => 'Pulang'])->assertRedirect();
        $this->assertSame('cancelled', $this->entry($cancelled)->status);
    }

    /** Spec 4A / U19–U22: daftar antrean pendaftaran. */
    public function test_queue_list_actions_follow_status(): void
    {
        $waiting = $this->walkIn($this->makePatient());
        $inTriage = $this->walkIn($this->makePatient());
        $inTriage->update(['status' => 'in_triage']);
        $exam = $this->walkIn($this->makePatient());
        $exam->update(['status' => 'in_exam']);

        $html = $this->asRole('registration')->get('/queue')->assertOk()
            ->assertSee(route('visits.ticket', $waiting), false)
            ->assertSee(route('visits.noshow', $waiting), false)
            ->assertSee('Ruang perawat')->assertSee('Ruang dokter')
            ->assertDontSee(route('visits.noshow', $inTriage), false)
            ->assertDontSee(route('visits.ticket', $exam), false);
        $this->assertStringNotContainsString('>Panggil<', $html->getContent());
    }

    public function test_u19_cancel_requires_reason_and_keeps_data(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $this->post("/visits/{$visit->id}/cancel", [])->assertSessionHasErrors('cancel_reason');
        $this->assertSame('triage_waiting', $visit->fresh()->status);
        $this->post("/visits/{$visit->id}/cancel", ['cancel_reason' => 'Pasien pulang'])->assertRedirect();
        $this->assertSame('cancelled', $visit->fresh()->status);
        $this->assertSame([], $this->triageOrder());
    }

    public function test_u20_no_show_leaves_call_queue(): void
    {
        $a = $this->walkIn($this->makePatient());
        $b = $this->walkIn($this->makePatient());
        $this->post("/visits/{$a->id}/no-show")->assertRedirect();
        $this->assertSame('no_show', $a->fresh()->status);
        $this->assertSame([$b->queue_code], $this->triageOrder());
        $this->post("/visits/{$a->id}/no-show")->assertStatus(409);
    }

    public function test_u21_ticket_reprint_from_queue_keeps_status(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $this->get("/visits/{$visit->id}/ticket");
        $this->get("/visits/{$visit->id}/ticket")->assertSee('Cetak ulang ke-2');
        $this->assertSame('triage_waiting', $visit->fresh()->status);
    }

    public function test_same_patient_twice_today_shows_warning(): void
    {
        $patient = $this->makePatient();
        $first = $this->walkIn($patient);
        $first->update(['status' => 'done']);
        $this->asRole('registration')->post("/patients/{$patient->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum'])
            ->assertSessionHas('warning', fn ($w) => str_contains($w, $first->queue_code));
    }

    /** Layar antrian tetap mengumumkan panggilan walau perawat langsung klik Mulai Periksa, dan dokter juga diumumkan. */
    public function test_queue_screen_announces_calls_even_after_start_and_doctor_call(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 2']);
        $entry = $this->entry($visit);
        $this->post("/triage/{$entry->id}/start");

        $this->getJson('/queue/screen/data')->assertOk()
            ->assertJsonFragment(['key' => $entry->id.':1', 'code' => $visit->queue_code, 'room' => 'Ruang Triase 2']);

        $this->post("/triage/{$entry->id}/finish", ['complaint' => 'Demam']);
        $doctorEntry = $this->entry($visit, 'doctor');
        $this->asRole('doctor')->post("/emr/queue/{$doctorEntry->id}/call")->assertRedirect();
        $this->asRole('registration')->getJson('/queue/screen/data')
            ->assertJsonFragment(['key' => $doctorEntry->id.':1', 'code' => $visit->queue_code, 'room' => 'Ruang Poli Umum']);

        $this->travel(3)->minutes();
        $this->getJson('/queue/screen/data')->assertJsonMissing(['key' => $entry->id.':1']);
    }

    public function test_nurse_can_open_queue_screen(): void
    {
        $this->asRole('nurse')->get('/queue/screen')->assertOk()->assertSee('Aktifkan suara panggilan');
        $this->asRole('cashier')->get('/queue/screen')->assertForbidden();
    }

    /** Halaman perawat memanggil via fetch dan membacakan nomor + ruang dari jawaban server. */
    public function test_triage_call_via_ajax_returns_called_number_for_voice(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 2'], $ajax)
            ->assertOk()->assertJson(['code' => $visit->queue_code, 'room' => 'Ruang Triase 2', 'key' => $this->entry($visit)->id.':1']);
        $entry = $this->entry($visit);
        $this->post("/triage/{$entry->id}/recall", [], $ajax)->assertOk()->assertJson(['code' => $visit->queue_code, 'room' => 'Ruang Triase 2']);
        $this->assertSame(2, $entry->fresh()->call_count);
        $this->get('/triage')->assertOk()->assertDontSee('Suara di komputer ini')->assertDontSee('QueueVoice');
    }

    /** Panggilan tampil di kartu poli pasien itu sendiri, bukan kartu triase terpisah. */
    public function test_queue_screen_shows_call_in_patient_poli_card(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $this->asRole('nurse')->post('/triage/call-next', ['room' => 'Ruang Triase 1']);
        $res = $this->getJson('/queue/screen/data')->assertOk()->assertJsonMissingPath('triage');
        $umum = collect($res->json('polis'))->firstWhere('key', 'umum');
        $this->assertSame($visit->queue_code, $umum['calling']);
        $this->assertSame('Ruang Triase 1', $umum['calling_room']);
        $this->assertSame('umum', $res->json('announcements.0.poli'));
    }

    /** Setelah Selesai Triase: dokter melihat pasiennya sendiri dengan hasil triase lengkap. */
    public function test_doctor_sees_own_patients_with_triage_results_after_triage(): void
    {
        $me = \App\Models\User::where('role', 'doctor')->firstOrFail();
        $other = \App\Models\User::factory()->create(['role' => 'doctor', 'outlet_id' => $this->outlet->id]);
        $mine = $this->walkIn($this->makePatient(['name' => 'Pasien Saya']), ['doctor_id' => $me->id]);
        $theirs = $this->walkIn($this->makePatient(['name' => 'Pasien Lain']), ['doctor_id' => $other->id]);
        foreach ([$mine, $theirs] as $v) {
            $entry = $this->entry($v);
            $this->asRole('nurse')->post("/triage/{$entry->id}/call", ['room' => 'Ruang Triase 1']);
            $this->post("/triage/{$entry->id}/start");
            $this->post("/triage/{$entry->id}/finish", ['complaint' => 'Demam tiga hari', 'td' => '110/70', 'suhu' => 38.2, 'spo2' => 97, 'notes' => 'Tampak lemas'])->assertRedirect('/triage');
        }
        $nurse = \App\Models\User::where('role', 'nurse')->first()->name;

        $this->actingAs($me)->get('/emr')->assertOk()
            ->assertSee('Pasien Saya')->assertDontSee('Pasien Lain')
            ->assertDontSee('Tampak lemas'); // Antrian Saya tidak membuka data medis (Spec Rekam Medis 2)
        $this->get("/emr/visits/{$mine->id}")->assertOk()
            ->assertSee('Hasil triase')->assertSee('Catatan perawat:')->assertSee('Tampak lemas')->assertSee($nurse);
    }

    /** Isian tanda vital di luar batas: pesan bahasa Indonesia, kunjungan tetap di triase. */
    public function test_triage_vital_out_of_range_shows_indonesian_message(): void
    {
        $visit = $this->walkIn($this->makePatient());
        $entry = $this->entry($visit);
        $this->asRole('nurse')->post("/triage/{$entry->id}/call", ['room' => 'Ruang Triase 1']);
        $this->post("/triage/{$entry->id}/start");
        $this->from("/triage/{$entry->id}")->post("/triage/{$entry->id}/finish", ['complaint' => 'pusing', 'rr' => 98])
            ->assertSessionHasErrors(['rr' => 'RR (napas) harus antara 5 dan 80.']);
        $this->assertSame('in_triage', $visit->fresh()->status);
        $this->get("/triage/{$entry->id}")->assertOk()->assertSee('Batas 20–250')->assertSee('RR (napas) harus antara 5 dan 80.');
    }

    /** Antrian Dokter: Panggil → Panggil Ulang → Lewati → Panggil berikutnya → Mulai periksa. */
    public function test_doctor_queue_call_recall_skip_and_start(): void
    {
        $a = $this->completeTriage($this->walkIn($this->makePatient(['name' => 'Pasien A'])));
        $b = $this->completeTriage($this->walkIn($this->makePatient(['name' => 'Pasien B'])));
        $ea = $this->entry($a, 'doctor');

        $this->asRole('doctor')->get('/emr')->assertOk()->assertSee('Antrian Saya')->assertSee(route('emr.queue.call', $ea), false);
        $this->post("/emr/queue/{$ea->id}/call")->assertRedirect("/emr/visits/{$a->id}"); // RM1: langsung membuka Pemeriksaan
        $this->assertSame(['called', 'Ruang Poli Umum', 1], [$ea->fresh()->status, $ea->fresh()->room, $ea->fresh()->call_count]);
        $this->post("/emr/queue/{$ea->id}/recall")->assertRedirect();
        $this->assertSame(2, $ea->fresh()->call_count);
        $this->getJson('/queue/screen/data')->assertOk()->assertJsonFragment(['key' => $ea->id.':2', 'room' => 'Ruang Poli Umum']); // dokter juga boleh membuka Layar Antrian
        $this->post("/emr/queue/{$ea->id}/skip")->assertRedirect();
        $this->assertSame('waiting', $ea->fresh()->status);

        // A dilewati ke bawah, jadi berikutnya B.
        $this->post('/emr/queue/call-next')->assertRedirect();
        $eb = $this->entry($b, 'doctor');
        $this->assertSame('called', $eb->fresh()->status);
        $this->get("/emr/visits/{$b->id}")->assertOk();
        $this->assertSame('serving', $eb->fresh()->status);
        $this->assertSame('in_exam', $b->fresh()->status);

        // Dokter lain tidak bisa memanggil pasien dokter ini.
        $other = \App\Models\User::factory()->create(['role' => 'doctor', 'outlet_id' => $this->outlet->id]);
        $a->update(['doctor_id' => \App\Models\User::where('role', 'doctor')->first()->id]);
        $this->actingAs($other)->post("/emr/queue/{$ea->id}/call")->assertForbidden();
    }

    public function test_doctor_picks_icd10_primary_and_extra_diagnosis(): void
    {
        $p = $this->makePatient();
        $this->asRole('registration')->post("/patients/{$p->id}/visits", ['poli' => 'umum', 'payer_type' => 'umum']);
        $visit = $this->completeTriage(\App\Models\Visit::firstOrFail());
        $this->asRole('doctor')->get("/emr/visits/{$visit->id}")->assertOk()->assertSee('A01.0 · Demam tifoid', false)->assertSee('Belum ada tindakan.');

        $this->asRole('doctor')->put("/emr/visits/{$visit->id}/finalize", ['dx_primary' => 'J06.9 · ISPA'])->assertSessionHasErrors('assessment');
        $this->asRole('doctor')->put("/emr/visits/{$visit->id}/finalize", ['assessment' => 'x', 'dx_primary' => 'ISPA saja'])->assertSessionHasErrors('dx_primary');
        $this->asRole('doctor')->put("/emr/visits/{$visit->id}/finalize", ['assessment' => 'ISPA', 'plan' => 'Istirahat', 'dx_primary' => 'J06.9 · ISPA', 'dx_extra' => ['i10'], 'procedures' => $visit->fresh()->consultation->procedures ?: [['tariff_id' => \App\Models\Tariff::firstOrFail()->id, 'qty' => 1]]])->assertRedirect('/emr');

        $dx = $visit->fresh()->consultation->diagnoses;
        $this->assertSame(['J06.9', 'I10'], array_column($dx, 'icd10'));
        $this->assertSame('Hipertensi esensial', $dx[1]['name']);
    }
}
