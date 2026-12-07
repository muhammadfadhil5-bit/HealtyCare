<?php

namespace Tests\Feature;

use App\Core\Inpatient\InpatientService as IP;
use App\Core\Inventory\StockService;
use App\Core\Outlet\ModuleResolver;
use App\Models\Admission;
use App\Models\Entity;
use App\Models\ErCase;
use App\Models\Invoice;
use App\Models\MedAdministration;
use App\Models\Patient;
use App\Models\RoomClass;
use App\Models\RoomRequest;
use App\Models\Tariff;
use App\Models\User;
use App\Models\WardStockRequest;
use Tests\LocalTestCase;

/** Spec Rawat Inap & Housekeeping (K14, K34): skenario RI01–RI18. */
class InpatientSpecTest extends LocalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(ModuleResolver::class)->flush();
        foreach (['vip' => 3000000, 'kelas1' => 2000000, 'kelas2' => 1000000, 'kelas3' => 500000] as $code => $dep) {
            RoomClass::create(['outlet_id' => $this->outlet->id, 'code' => $code, 'name' => $code, 'deposit' => $dep, 'max_escorts' => 1, 'escort_fee' => $code === 'kelas2' ? 25000 : 0]);
        }
    }

    private function room(string $code, string $class = 'kelas2', float $rate = 300000, string $status = 'available'): object
    {
        return Entity::for('rooms')->newQuery()->create(['outlet_id' => $this->outlet->id, 'code' => $code, 'name' => "Kamar $code", 'class' => $class,
            'rate_per_night' => $rate, 'status' => $status, 'is_active' => true]);
    }

    private function nurse(): User
    {
        return User::where('role', 'ward_nurse')->firstOrFail();
    }

    private function doctor(): User
    {
        return User::where('role', 'doctor')->firstOrFail();
    }

    private function reserve(array $over = [], ?Patient $p = null): RoomRequest
    {
        $p ??= $this->makePatient();
        $this->asRole('registration')->post('/inpatient/reservasi', $over + ['patient_id' => $p->id, 'reason' => 'Demam tifoid', 'room_class' => 'kelas2',
            'planned_at' => now()->addHour()->format('Y-m-d H:i'), 'payer_type' => 'bpjs'])->assertSessionHasNoErrors();

        return RoomRequest::where('patient_id', $p->id)->latest('created_at')->firstOrFail();
    }

    /** Permintaan BPJS (tanpa deposit) → terima → check-in. */
    private function admit(string $roomCode = '201', float $rate = 300000, array $escorts = []): Admission
    {
        $room = $this->room($roomCode, 'kelas2', $rate);
        $req = $this->reserve();
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/terima", ['room_id' => $room->id])->assertSessionHasNoErrors();
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/check-in", ['escorts' => $escorts])->assertSessionHasNoErrors();

        return Admission::where('request_id', $req->id)->firstOrFail();
    }

    private function openShift(): void
    {
        $this->asRole('cashier')->post('/billing/shift/open', ['opening_cash' => 500000])->assertSessionHasNoErrors();
    }

    private function drug(string $code = 'CEFT', float $wardStock = 0): object
    {
        $item = Entity::for('items')->newQuery()->create(['code' => $code, 'name' => 'Ceftriaxone 1 g', 'category' => 'obat', 'unit' => 'vial', 'price_sell' => 25000, 'is_active' => true]);
        StockService::receive($this->outlet->id, $item->id, 50, null, null, 'purchase', null, null, 'Stok awal');
        if ($wardStock > 0) {
            StockService::receive($this->outlet->id, $item->id, $wardStock, null, null, 'transfer_in', null, null, 'Stok ruangan', IP::WARD);
        }

        return $item;
    }

    private function dischargeData(): array
    {
        return ['discharge_type' => 'pulang', 'data' => ['final_dx' => 'A01.0 · Demam tifoid', 'condition' => 'Membaik']];
    }

    public function test_ri01_igd_to_checkin(): void
    {
        $this->scheduleDoctor($this->doctor(), 'igd');
        $room = $this->room('201');
        $this->asRole('nurse')->post('/igd/daftar', ['identity_known' => '1', 'name' => 'Sari', 'birth_date' => '1990-01-01', 'sex' => 'P',
            'arrival_mode' => 'sendiri', 'complaint' => 'Sesak', 'payer_type' => 'bpjs'])->assertSessionHasNoErrors();
        $c = ErCase::firstOrFail();
        $req = IP::request($c->patient, 'igd', ['reason' => 'Pneumonia', 'room_class' => 'kelas2'], $this->doctor(), $c->visit);
        $this->actingAs($this->nurse())->get('/inpatient/permintaan')->assertOk()->assertSee('Pneumonia');
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/terima", ['room_id' => $room->id])->assertSessionHasNoErrors();
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/check-in")->assertSessionHasNoErrors();
        $a = Admission::firstOrFail();
        $this->assertSame('done', $req->fresh()->status);
        $this->assertSame(['admitted', '201'], [$a->status, $a->room_code]);
        $this->assertSame('occupied', Entity::for('rooms')->newQuery()->find($room->id)->status);
        $this->assertSame($c->visit_id, $a->visit_id); // tagihan IGD masuk folio
    }

    public function test_ri02_reject_needs_reason(): void
    {
        $req = $this->reserve();
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/tolak", ['reject_reason' => ''])->assertSessionHasErrors(['reject_reason' => 'Isi alasan penolakan.']);
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/tolak", ['reject_reason' => 'Kamar penuh'])->assertSessionHasNoErrors();
        $this->assertSame(['rejected', 'Kamar penuh'], [$req->fresh()->status, $req->fresh()->reject_reason]);
    }

    public function test_ri03_poli_umum_needs_deposit(): void
    {
        $room = $this->room('201');
        $req = $this->reserve(['payer_type' => 'umum']);
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/terima", ['room_id' => $room->id])->assertSessionHasNoErrors();
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/check-in")
            ->assertSessionHasErrors(['deposit' => 'Deposit belum dibayar. Arahkan pasien/keluarga ke kasir.']);
        $this->openShift();
        $this->asRole('cashier')->post("/billing/invoices/{$req->fresh()->invoice_id}/deposit", ['method' => 'tunai', 'amount' => 1000000])->assertSessionHasNoErrors();
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/check-in")->assertSessionHasNoErrors();
        $this->assertSame('done', $req->fresh()->status);
        $this->assertEquals(0, Invoice::find($req->fresh()->invoice_id)->paid); // deposit bukan pembayaran tagihan
    }

    public function test_ri04_reservation_uses_duty_doctor(): void
    {
        $this->scheduleDoctor($this->doctor(), 'igd');
        $a = $this->admit();
        $this->assertSame($this->doctor()->id, $a->doctor_id);
        $this->assertSame('reservasi', $a->source);
    }

    public function test_ri05_igd_deposit_overdue_after_24h(): void
    {
        $this->travelTo(now()->setTime(14, 0));
        $this->scheduleDoctor($this->doctor(), 'igd');
        $room = $this->room('201');
        $this->asRole('nurse')->post('/igd/daftar', ['identity_known' => '1', 'name' => 'Sari', 'birth_date' => '1990-01-01', 'sex' => 'P',
            'arrival_mode' => 'sendiri', 'complaint' => 'Sesak'])->assertSessionHasNoErrors();
        $c = ErCase::firstOrFail();
        $req = IP::request($c->patient, 'igd', ['reason' => 'Pneumonia', 'room_class' => 'kelas2'], $this->doctor(), $c->visit);
        IP::accept($req, $room->id, $this->nurse());
        $a = IP::checkIn($req->fresh(), [], $this->nurse()); // IGD Umum boleh check-in tanpa deposit
        $this->assertFalse(IP::depositOverdue($a));
        $this->travelTo(now()->addDay()->addMinute());
        $this->assertTrue(IP::depositOverdue($a->fresh()));
        $this->actingAs($this->nurse())->get('/inpatient')->assertSee('Deposit lewat 24 jam');
        $this->asRole('cashier')->get('/billing/deposit-ranap')->assertOk()->assertSee('Deposit lewat 24 jam');
    }

    public function test_ri06_cleaning_room_not_selectable(): void
    {
        $this->room('202', status: 'cleaning');
        $req = $this->reserve();
        $this->actingAs($this->nurse())->get('/inpatient/permintaan')->assertOk()->assertDontSee('value="'.Entity::for('rooms')->newQuery()->where('code', '202')->value('id').'"', false);
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$req->id}/terima", ['room_id' => Entity::for('rooms')->newQuery()->where('code', '202')->value('id')])
            ->assertSessionHasErrors(['room_id' => 'Kamar ini belum siap dipakai. Pilih kamar berstatus Siap.']);
    }

    public function test_ri07_same_room_two_nurses(): void
    {
        $room = $this->room('201');
        $r1 = $this->reserve();
        $r2 = $this->reserve();
        $this->actingAs($this->nurse())->post("/inpatient/permintaan/{$r1->id}/terima", ['room_id' => $room->id])->assertSessionHasNoErrors();
        $this->asRole('nurse')->post("/inpatient/permintaan/{$r2->id}/terima", ['room_id' => $room->id])
            ->assertSessionHasErrors(['room_id' => 'Kamar 201 baru saja dipakai untuk pasien lain. Pilih kamar lain.']);
        $this->assertSame('waiting', $r2->fresh()->status);
    }

    public function test_ri08_order_then_give(): void
    {
        $this->travelTo(now()->setTime(7, 0));
        $a = $this->admit();
        $item = $this->drug(wardStock: 5);
        $this->actingAs($this->doctor())->post("/inpatient/{$a->id}/obat", ['item_id' => $item->id, 'dose' => '1 g', 'route' => 'IV', 'times' => '08.00, 20.00'])->assertSessionHasNoErrors();
        $this->travelTo(now()->setTime(8, 10));
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/pemberian", ['item_id' => $item->id, 'scheduled_at' => today()->format('Y-m-d').' 08:00', 'qty' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(4, StockService::balance($this->outlet->id, $item->id, IP::WARD));
        $this->assertTrue(Invoice::find($a->invoice_id)->items()->where('description', 'like', 'Obat: Ceftriaxone%')->exists());
        $this->travelTo(now()->setTime(20, 31));
        $slots = IP::schedule(collect([$a->fresh()]), today());
        $this->assertNotNull($slots[0]['given']);
        $this->assertTrue($slots[1]['late']);
    }

    public function test_ri09_give_without_order(): void
    {
        $a = $this->admit();
        $item = $this->drug(wardStock: 5);
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/pemberian", ['item_id' => $item->id, 'qty' => 1])
            ->assertSessionHasErrors(['item_id' => 'Obat ini tidak ada di instruksi dokter yang aktif.']);
    }

    public function test_ri10_ward_stock_empty_then_refill(): void
    {
        $this->travelTo(now()->setTime(7, 0));
        $a = $this->admit();
        $item = $this->drug();
        IP::orderMed($a, ['item_id' => $item->id, 'dose' => '1 g', 'times' => '08:00'], $this->doctor());
        $at = today()->format('Y-m-d').' 08:00';
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/pemberian", ['item_id' => $item->id, 'scheduled_at' => $at])
            ->assertSessionHasErrors(['qty' => 'Stok Ceftriaxone 1 g di ruangan tidak cukup. Minta isi ulang dulu.']);
        $this->actingAs($this->nurse())->post('/inpatient/stok-ruangan', ['item_id' => $item->id, 'qty' => 10])->assertSessionHasNoErrors();
        $r = WardStockRequest::firstOrFail();
        $this->asRole('pharmacist')->post("/inpatient/stok-ruangan/{$r->id}/kirim")->assertSessionHasNoErrors();
        $this->actingAs($this->nurse())->post("/inpatient/stok-ruangan/{$r->id}/terima")->assertSessionHasNoErrors();
        $this->assertEquals(40, StockService::balance($this->outlet->id, $item->id));
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/pemberian", ['item_id' => $item->id, 'scheduled_at' => $at])->assertSessionHasNoErrors();
        $this->assertEquals(9, StockService::balance($this->outlet->id, $item->id, IP::WARD));
    }

    private function roomTotal(Admission $a): float
    {
        return (float) Invoice::find($a->invoice_id)->items()->where('scope', 'kamar')->sum('amount');
    }

    public function test_ri11_folio_nights(): void
    {
        foreach ([[6, 0, 300000], [73, 30, 900000], [74, 30, 1200000]] as $i => [$h, $m, $total]) {
            $this->travelTo(now()->startOfDay()->addDays(10 * $i)->setTime(14, 0));
            $a = $this->admit('2'.$i);
            $this->travelTo(now()->addHours($h)->addMinutes($m));
            $this->actingAs($this->doctor())->post("/inpatient/{$a->id}/izin-pulang", $this->dischargeData())->assertSessionHasNoErrors();
            $this->assertEquals($total, $this->roomTotal($a->fresh()), "F$i");
        }
    }

    public function test_ri12_transfer_and_settlement(): void
    {
        $this->travelTo(now()->setTime(14, 0));
        $a = $this->admit('201', 300000);
        $k1 = $this->room('101', 'kelas1', 500000);
        $this->travelTo(now()->addHours(30)); // 07/12 20.00
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/pindah", ['room_id' => $k1->id, 'reason' => ''])->assertSessionHasErrors(['reason' => 'Isi alasan pindah kamar.']);
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/pindah", ['room_id' => $k1->id, 'reason' => 'Minta naik kelas'])->assertSessionHasNoErrors();
        $this->travelTo(now()->addHours(18)); // 08/12 14.00
        $this->actingAs($this->doctor())->post("/inpatient/{$a->id}/izin-pulang", $this->dischargeData())->assertSessionHasNoErrors();
        $this->assertEquals(800000, $this->roomTotal($a));
        $this->assertSame('cleaning', Entity::for('rooms')->newQuery()->where('code', '201')->value('status'));
        $this->assertSame('occupied', Entity::for('rooms')->newQuery()->where('code', '101')->value('status'));
    }

    public function test_ri13_extra_service(): void
    {
        $a = $this->admit();
        $t = Tariff::where('code', 'LYN-MAKAN')->firstOrFail();
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/layanan", ['extra_tariff_id' => $t->id, 'qty' => 2])->assertSessionHasNoErrors();
        $it = Invoice::find($a->invoice_id)->items()->where('code', 'LYN-MAKAN')->firstOrFail();
        $this->assertEquals(2, $it->qty);
        $this->assertSame($this->nurse()->name, $it->performer_name);
        $this->assertStringContainsString($this->nurse()->name, $it->description);
    }

    public function test_ri14_full_discharge_flow(): void
    {
        $a = $this->admit();
        $this->actingAs($this->doctor())->post("/inpatient/{$a->id}/izin-pulang", ['discharge_type' => 'pulang', 'data' => ['condition' => 'Baik']])
            ->assertSessionHasErrors(['data.final_dx' => 'Isi diagnosa akhir sebelum memberi izin pulang.']);
        $this->actingAs($this->doctor())->post("/inpatient/{$a->id}/izin-pulang", $this->dischargeData())->assertSessionHasNoErrors();
        $this->openShift();
        $this->asRole('cashier')->post("/billing/admissions/{$a->id}/settlement")->assertSessionHasNoErrors();
        $inv = Invoice::find($a->invoice_id);
        $this->assertNotNull($inv->locked_at);
        if ($inv->status !== 'paid') {
            \App\Models\Payment::create(['invoice_id' => $inv->id, 'method' => 'tunai', 'amount' => $inv->remaining, 'kind' => 'payment', 'status' => 'accepted', 'paid_at' => now(),
                'cashier_id' => User::where('role', 'cashier')->value('id')]);
            \App\Core\Billing\BillingService::recalc($inv->fresh());
        }
        $this->assertSame('ready_checkout', $a->fresh()->status);
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/check-out")->assertSessionHasNoErrors();
        $this->actingAs($this->nurse())->post("/housekeeping/kamar/{$a->room_id}/cleaned")->assertSessionHasNoErrors();
        $this->assertSame('done', $a->fresh()->status);
        $this->assertSame('available', Entity::for('rooms')->newQuery()->find($a->room_id)->status);
    }

    public function test_ri15_checkout_before_settlement(): void
    {
        $a = $this->admit();
        IP::discharge($a, $this->dischargeData(), $this->doctor());
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/check-out")
            ->assertSessionHasErrors(['checkout' => 'Folio belum lunas. Selesaikan pembayaran di kasir dulu.']);
    }

    public function test_ri16_nurse_procedure_fee(): void
    {
        $a = $this->admit();
        $t = Tariff::where('code', 'KEP-BALUT')->firstOrFail();
        $this->actingAs($this->nurse())->post("/inpatient/{$a->id}/tindakan", ['tariff_id' => $t->id])->assertSessionHasNoErrors();
        $it = Invoice::find($a->invoice_id)->items()->where('code', 'KEP-BALUT')->firstOrFail();
        $this->assertSame($this->nurse()->id, (int) $it->performer_id);
        $fee = Entity::for('doctor_fees')->newQuery()->where('doctor_id', (string) $this->nurse()->id)->firstOrFail();
        $this->assertEquals(4000, $fee->amount);
    }

    public function test_ri17_duty_doctor_not_dpjp(): void
    {
        $andi = $this->doctor();
        $budi = User::create(['name' => 'dr. Budi', 'email' => 'budi@test.local', 'password' => 'x', 'role' => 'doctor', 'outlet_id' => $andi->outlet_id]);
        $this->scheduleDoctor($andi, 'igd');
        $a = $this->admit();
        $item = $this->drug(wardStock: 2);
        $this->actingAs($budi)->post("/inpatient/{$a->id}/obat", ['item_id' => $item->id, 'dose' => '1 g', 'times' => '08:00'])->assertSessionHasNoErrors();
        $this->actingAs($budi)->post("/inpatient/{$a->id}/izin-pulang", $this->dischargeData())->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertSame($budi->id, $a->medOrders()->first()->doctor_id);
        $this->assertSame($budi->id, $a->discharged_by);
        $this->assertSame($andi->id, $a->doctor_id);
    }

    public function test_ri18_offline_local_records_sync(): void
    {
        $this->travelTo(now()->setTime(7, 0));
        $a = $this->admit();
        $item = $this->drug(wardStock: 2);
        IP::orderMed($a, ['item_id' => $item->id, 'dose' => '1 g', 'times' => '08:00'], $this->doctor());
        IP::give($a, $item->id, today()->format('Y-m-d').' 08:00', 1, $this->nurse());
        $this->assertSame(1, MedAdministration::count()); // tersimpan di server lokal; Syncable mengirim saat online
        foreach ([Admission::class, MedAdministration::class] as $m) {
            $this->assertContains(\App\Core\Sync\Syncable::class, class_uses_recursive($m), $m);
        }
    }

    // ---- Tambahan: kalender okupansi & indikator BOR/ALOS ----

    private function stay(object $room, string $in, ?string $out): Admission
    {
        $p = $this->makePatient();
        $v = \App\Models\Visit::create(['outlet_id' => $this->outlet->id, 'patient_id' => $p->id, 'visit_date' => substr($in, 0, 10), 'poli' => 'ranap', 'queue_no' => random_int(100, 999), 'status' => 'done', 'payer_type' => 'bpjs']);
        $inv = \App\Core\Billing\BillingService::openForVisit($v);

        return Admission::create(['outlet_id' => $this->outlet->id, 'patient_id' => $p->id, 'visit_id' => $v->id, 'invoice_id' => $inv->id, 'room_id' => $room->id, 'room_code' => $room->code, 'room_class' => $room->class,
            'rate' => $room->rate_per_night, 'check_in' => substr($in, 0, 10), 'checked_in_at' => $in, 'checked_out_at' => $out, 'status' => $out ? 'done' : 'admitted', 'discharge_type' => $out ? 'pulang' : null,
            'room_history' => [['room_id' => $room->id, 'code' => $room->code, 'class' => $room->class, 'rate' => (float) $room->rate_per_night, 'from' => $in]]]);
    }

    public function test_occupancy_indicators_bor_alos(): void
    {
        $this->travelTo('2026-12-20 12:00');
        $a = $this->room('201');
        $this->room('202');
        $this->stay($a, '2026-12-01 14:00', '2026-12-04 10:00'); // 4 hari sensus, lama rawat 3 hari
        $r = \App\Core\Inpatient\OccupancyService::indicators(\Carbon\Carbon::parse('2026-12-01'), \Carbon\Carbon::parse('2026-12-10'));
        $this->assertSame([2, 10, 4, 1], [$r['beds'], $r['days'], $r['patient_days'], $r['discharged']]);
        $this->assertEquals([20.0, 3.0, 0.5, 16.0], [$r['bor'], $r['alos'], $r['bto'], $r['toi']]);
        $this->assertEquals(20.0, $r['by_class']['kelas2']['bor']); // 4 / (2 × 10)
        $this->actingAs($this->nurse())->get('/inpatient/laporan?from=2026-12-01&to=2026-12-10')->assertOk()->assertSee('20%')->assertSee('3 hari');
        $this->actingAs($this->nurse())->get('/inpatient/laporan?from=2026-12-10&to=2026-12-01')->assertSessionHasErrors(['to' => 'Tanggal akhir harus sesudah tanggal awal.']);
    }

    public function test_occupancy_calendar_shows_stays_and_reservations(): void
    {
        $this->travelTo('2026-12-07 09:00');
        $a = $this->room('201');
        $p = $this->makePatient(['name' => 'Rudi Hartono']);
        $adm = $this->stay($a, '2026-12-06 14:00', null);
        $adm->update(['patient_id' => $p->id]);
        $this->reserve(['planned_at' => '2026-12-09 08:00']);
        $this->reserve(['planned_at' => '2026-12-09 10:00']);
        $cal = \App\Core\Inpatient\OccupancyService::calendar(\Carbon\Carbon::parse('2026-12-06'), 7);
        $this->assertArrayHasKey('2026-12-07', $cal['grid'][$a->id]);
        $this->assertArrayNotHasKey('2026-12-05', $cal['grid'][$a->id]);
        $this->assertSame(2, $cal['reserved']['kelas2']['2026-12-09']);
        $this->actingAs($this->nurse())->get('/inpatient/kalender?from=2026-12-06&days=7')->assertOk()->assertSee('Rudi Hartono')->assertSee('⚠');
    }
}
