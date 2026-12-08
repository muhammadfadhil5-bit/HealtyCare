<?php

namespace Tests\Feature;

use App\Core\Sync\DocNumber;
use App\Core\Sync\FileChunks;
use App\Core\Sync\Outbox;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spec Sinkronisasi WebSocket §17: skenario uji. */
class SinkronisasiSpecTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['erp.mode' => 'cloud']);
    }

    /** @return array{0: Outlet, 1: string} */
    private function outlet(string $code): array
    {
        $org = DB::table('organizations')->value('id') ?? tap((string) Str::uuid(), fn ($id) => DB::table('organizations')->insert(['id' => $id, 'name' => 'HC', 'code' => 'HC', 'created_at' => now(), 'updated_at' => now()]));
        $key = Str::random(48);
        $o = Outlet::create(['organization_id' => $org, 'name' => "Klinik $code", 'code' => $code, 'classification' => 'pratama', 'services' => ['rawat_jalan'], 'payers' => ['umum'],
            'status' => 'active', 'activated_at' => now(), 'sync_key_hash' => Outlet::hashToken($key), 'last_seen_at' => now()]);

        return [$o, $key];
    }

    private function push(string $key, array $records, array $extra = [])
    {
        return $this->postJson('/api/sync/push', ['records' => $records] + $extra, ['X-Outlet-Key' => $key]);
    }

    private function patientRec(Outlet $o, array $over = []): array
    {
        $id = $over['id'] ?? (string) Str::uuid();

        return ['entity' => 'patients', 'entity_id' => $id, 'version' => 1, 'payload' => $over + ['id' => $id, 'outlet_id' => $o->id, 'mrn' => $o->code.'-'.rand(1000, 9999),
            'name' => 'Budi', 'birth_date' => '1990-01-01', 'sex' => 'L', 'is_active' => true, 'version' => 1, 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]];
    }

    /** Pasien + kunjungan + tagihan dari outlet. */
    private function chain(Outlet $o): array
    {
        $p = $this->patientRec($o);
        $vid = (string) Str::uuid();
        $iid = (string) Str::uuid();
        $v = ['entity' => 'visits', 'entity_id' => $vid, 'version' => 1, 'payload' => ['id' => $vid, 'outlet_id' => $o->id, 'patient_id' => $p['entity_id'], 'visit_date' => today()->toDateString(),
            'poli' => 'umum', 'payer_type' => 'umum', 'status' => 'selesai', 'queue_no' => 1, 'version' => 1, 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]];
        $i = ['entity' => 'invoices', 'entity_id' => $iid, 'version' => 1, 'payload' => ['id' => $iid, 'outlet_id' => $o->id, 'visit_id' => $vid, 'number' => DocNumber::prefix('INV', $o->code).rand(1000, 9999),
            'total' => 100000, 'status' => 'paid', 'version' => 1, 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()]];

        return [$p, $v, $i];
    }

    private function paymentRec(string $invoiceId, string $paidAt): array
    {
        $id = (string) Str::uuid();

        return ['entity' => 'payments', 'entity_id' => $id, 'version' => 1, 'payload' => ['id' => $id, 'invoice_id' => $invoiceId, 'method' => 'tunai', 'amount' => 100000, 'kind' => 'payment',
            'cashier_id' => 1, 'paid_at' => $paidAt, 'version' => 1, 'created_at' => $paidAt, 'updated_at' => $paidAt]];
    }

    public function test_1_document_numbers_carry_outlet_code_and_cloud_uses_pst(): void
    {
        [$k1] = $this->outlet('K1');
        [$k2] = $this->outlet('K2');
        config(['erp.mode' => 'local']);
        $a = DocNumber::next('INV', $k1->id, 'invoices', 'number');
        $b = DocNumber::next('INV', $k2->id, 'invoices', 'number');
        $this->assertSame('INV-K1-'.now()->format('ym').'-0001', $a);
        $this->assertSame('INV-K2-'.now()->format('ym').'-0001', $b);
        $this->assertSame('INV-K1-'.now()->format('ym').'-0002', DocNumber::next('INV', $k1->id, 'invoices', 'number'));
        config(['erp.mode' => 'cloud']);
        $this->assertSame('DST-PST-'.now()->format('ym').'-0001', DocNumber::next('DST', null, 'e_distributions', 'dist_no'));
    }

    public function test_2_and_6_outbox_sends_money_first_and_parents_before_children(): void
    {
        $ins = fn ($entity, $id, $prio, $seq, $dep = null) => DB::table('sync_outbox')->insert(['entity' => $entity, 'entity_id' => $id, 'version' => 1, 'payload' => '{}', 'status' => 'pending',
            'priority' => $prio, 'seq' => $seq, 'depends_on' => $dep, 'created_at' => now(), 'updated_at' => now()]);
        $ins('attendance_logs', 'a1', 4, 1);
        $ins('visits', 'v1', 2, 2);
        $ins('invoices', 'i1', 1, 3, 'visits:v1');
        $ins('payments', 'p1', 1, 4, 'invoices:i1');
        $order = Outbox::batch()->pluck('entity_id')->all();
        $this->assertSame(['v1', 'i1', 'p1', 'a1'], $order);
        // Putus setelah sebagian ack: sisanya tetap pending dan dikirim berikutnya.
        Outbox::applyAcks([['entity' => 'visits', 'entity_id' => 'v1', 'version' => 1, 'status' => 'applied'], ['entity' => 'invoices', 'entity_id' => 'i1', 'version' => 1, 'status' => 'applied']]);
        $this->assertSame(['p1', 'a1'], Outbox::batch()->pluck('entity_id')->all());
        $this->assertSame(2, Outbox::batch(2, 1)->count() >= 1 ? 2 : 0);
    }

    public function test_3_sending_twice_stores_once_and_second_ack_applied(): void
    {
        [$o, $key] = $this->outlet('K1');
        $rec = $this->patientRec($o);
        $this->push($key, [$rec])->assertOk()->assertJsonPath('acks.0.status', 'applied');
        $this->push($key, [$rec])->assertOk()->assertJsonPath('acks.0.status', 'applied');
        $this->assertSame(1, DB::table('sync_inbox')->count());
        $this->assertSame(1, DB::table('patients')->where('id', $rec['entity_id'])->count());
    }

    public function test_4_failed_record_is_not_accepted_and_becomes_stuck_after_five(): void
    {
        [$o, $key] = $this->outlet('K1');
        $id = (string) Str::uuid();
        $bad = ['entity' => 'patients', 'entity_id' => $id, 'version' => 1, 'payload' => ['id' => $id, 'outlet_id' => $o->id]];   // kolom wajib kosong → gagal
        $res = $this->push($key, [$bad])->assertOk();
        $this->assertSame('failed', $res->json('acks.0.status'));
        $this->assertSame([], $res->json('accepted'));
        DB::table('sync_outbox')->insert(['entity' => 'patients', 'entity_id' => $id, 'version' => 1, 'payload' => '{}', 'status' => 'pending', 'priority' => 2, 'seq' => 1, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < 5; $i++) {
            Outbox::applyAcks($res->json('acks'));
        }
        $this->assertSame('stuck', DB::table('sync_outbox')->value('status'));
        $this->assertSame(1, Outbox::stats()['stuck']);
    }

    public function test_5_payment_before_invoice_is_deferred_then_applied(): void
    {
        [$o, $key] = $this->outlet('K1');
        [$p, $v, $i] = $this->chain($o);
        $pay = $this->paymentRec($i['entity_id'], now()->toDateTimeString());
        $res = $this->push($key, [$p, $v, $pay])->assertOk();
        $this->assertSame('deferred', $res->json('acks.2.status'));
        $this->assertStringContainsString('Menunggu data tagihan dari outlet.', $res->json('acks.2.error'));
        $this->assertFalse(DB::table('payments')->where('id', $pay['entity_id'])->exists());
        $this->push($key, [$i])->assertOk()->assertJsonPath('acks.0.status', 'applied');
        $this->assertTrue(DB::table('payments')->where('id', $pay['entity_id'])->exists());
        $this->assertSame('applied', DB::table('sync_inbox')->where('entity_id', $pay['entity_id'])->value('status'));
        // Outlet mengirim ulang pembayaran (ack pertama deferred): tetap satu, status applied.
        $this->push($key, [$pay])->assertJsonPath('acks.0.status', 'applied');
        $this->assertSame(1, DB::table('payments')->where('id', $pay['entity_id'])->count());
    }

    public function test_7_closed_period_is_rejected_and_becomes_finance_exception(): void
    {
        [$o, $key] = $this->outlet('K1');
        [$p, $v, $i] = $this->chain($o);
        $period = now()->subMonth()->format('Y-m');
        DB::table('finance_periods')->insert(['period' => $period, 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);
        $pay = $this->paymentRec($i['entity_id'], now()->subMonth()->startOfMonth()->addDays(28)->toDateTimeString());
        $res = $this->push($key, [$p, $v, $i, $pay])->assertOk();
        $this->assertSame('rejected', $res->json('acks.3.status'));
        $this->assertStringContainsString('masuk ke periode yang sudah ditutup dan diteruskan ke Finance', $res->json('acks.3.error'));
        $this->assertTrue(DB::table('payments')->where('id', $pay['entity_id'])->exists());
        // Ack rejected → outbox ditandai terkirim.
        DB::table('sync_outbox')->insert(['entity' => 'payments', 'entity_id' => $pay['entity_id'], 'version' => 1, 'payload' => '{}', 'status' => 'pending', 'priority' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Outbox::applyAcks([$res->json('acks.3')]);
        $this->assertSame('sent', DB::table('sync_outbox')->value('status'));
    }

    public function test_8_cloud_change_reaches_outlet_through_cursor_pull(): void
    {
        [$o, $key] = $this->outlet('K1');
        $tariff = \App\Models\Tariff::create(['code' => 'T-1', 'name' => 'Konsultasi', 'category' => 'konsultasi', 'price' => 50000, 'is_active' => true]);
        $this->assertDatabaseHas('change_log', ['table_name' => 'tariffs', 'row_id' => $tariff->id]);
        $page = $this->getJson('/api/sync/pull?cursor=0', ['X-Outlet-Key' => $key])->assertOk();
        $this->assertSame($tariff->id, $page->json('tables.tariffs.0.id'));
        $cursor = $page->json('cursor');
        $this->assertGreaterThan(0, $cursor);
        $this->assertSame([], $this->getJson('/api/sync/pull?cursor='.$cursor, ['X-Outlet-Key' => $key])->json('tables'));
        $tariff->update(['price' => 60000]);
        $this->assertEquals(60000, (float) $this->getJson('/api/sync/pull?cursor='.$cursor, ['X-Outlet-Key' => $key])->json('tables.tariffs.0.price'));
    }

    public function test_9_two_way_conflict_latest_wins_and_loser_is_kept(): void
    {
        [$o, $key] = $this->outlet('K1');
        $id = (string) Str::uuid();
        DB::table('bookings')->insert(['id' => $id, 'outlet_id' => $o->id, 'patient_name' => 'Ani', 'phone' => '0812', 'visit_date' => today()->toDateString(), 'service' => 'umum',
            'status' => 'batal', 'version' => 3, 'created_at' => now()->subHour(), 'updated_at' => now()->subMinutes(5)]);   // diubah di cloud jam 10:00
        $rec = ['entity' => 'bookings', 'entity_id' => $id, 'version' => 3, 'payload' => ['id' => $id, 'outlet_id' => $o->id, 'patient_name' => 'Ani', 'phone' => '0812',
            'visit_date' => today()->toDateString(), 'service' => 'umum', 'status' => 'hadir', 'version' => 3]];   // diubah di outlet jam 10:05
        $this->push($key, [$rec])->assertJsonPath('acks.0.status', 'applied');
        $this->assertSame('hadir', DB::table('bookings')->where('id', $id)->value('status'));
        $c = DB::table('sync_conflicts')->first();
        $this->assertSame('local', $c->winner);
        $this->assertSame('batal', json_decode($c->losing_payload, true)['status']);
        $this->assertGreaterThan(3, (int) DB::table('bookings')->where('id', $id)->value('version'));
    }

    public function test_10_same_nik_is_merged_automatically(): void
    {
        [$k1, $key1] = $this->outlet('K1');
        [$k2, $key2] = $this->outlet('K2');
        $first = $this->patientRec($k1, ['nik' => '3201010101010001', 'created_at' => now()->subMinute()->toDateTimeString()]);
        $this->push($key1, [$first])->assertOk();
        [$p, $v] = $this->chain($k2);
        $p['payload']['nik'] = '3201010101010001';
        $v['payload']['patient_id'] = $p['entity_id'];
        $this->push($key2, [$p, $v])->assertOk();
        $this->assertSame($first['entity_id'], DB::table('patients')->where('id', $p['entity_id'])->value('merged_into_id'));
        $this->assertSame($first['entity_id'], DB::table('visits')->where('id', $v['entity_id'])->value('patient_id'));
        $this->assertStringContainsString($p['payload']['mrn'], (string) DB::table('patients')->where('id', $first['entity_id'])->value('temp_mrn'));
        $this->assertTrue(DB::table('change_log')->where('table_name', 'patients')->where('outlet_id', $k1->id)->exists());
        $this->assertTrue(DB::table('change_log')->where('table_name', 'patients')->where('outlet_id', $k2->id)->exists());
        // PT-6: Pendaftaran outlet asal pasien kedua membatalkan gabung.
        $reg = User::factory()->create(['role' => 'registration', 'outlet_id' => $k2->id, 'account_type' => 'OUTLET']);
        $dup = DB::table('patient_duplicates')->first();
        $this->assertSame('merged', $dup->status);
        \App\Core\Sync\PatientMatcher::undo($dup->id, $reg->id);
        $this->assertNull(DB::table('patients')->where('id', $p['entity_id'])->value('merged_into_id'));
        $this->assertSame($p['entity_id'], DB::table('visits')->where('id', $v['entity_id'])->value('patient_id'));
    }

    public function test_11_same_identity_without_nik_is_only_a_candidate(): void
    {
        [$k1, $key1] = $this->outlet('K1');
        [$k2, $key2] = $this->outlet('K2');
        $this->push($key1, [$this->patientRec($k1, ['name' => 'Siti Aminah', 'created_at' => now()->subMinute()->toDateTimeString()])]);
        $second = $this->patientRec($k2, ['name' => 'siti aminah']);
        $this->push($key2, [$second]);
        $dup = DB::table('patient_duplicates')->first();
        $this->assertSame('pending', $dup->status);
        $this->assertSame($k2->id, $dup->outlet_id);
        $this->assertNull(DB::table('patients')->where('id', $second['entity_id'])->value('merged_into_id'));
        $this->assertCount(1, $this->getJson('/api/sync/duplicates', ['X-Outlet-Key' => $key2])->json('rows'));
        $this->assertCount(0, $this->getJson('/api/sync/duplicates', ['X-Outlet-Key' => $key1])->json('rows'));
        $this->postJson('/api/sync/duplicates/'.$dup->id, ['action' => 'merge'], ['X-Outlet-Key' => $key2])->assertOk();
        $this->assertSame($dup->candidate_id, DB::table('patients')->where('id', $second['entity_id'])->value('merged_into_id'));
    }

    public function test_13_revoked_token_is_rejected_and_audited(): void
    {
        [$o, $key] = $this->outlet('K1');
        $it = User::factory()->create(['role' => 'it']);
        $this->actingAs($it)->post(route('outlets.revoke-sync', $o))->assertSessionHas('token');
        $this->assertNull($o->fresh()->sync_key_hash);
        $this->push($key, [$this->patientRec($o)])->assertStatus(401)->assertJsonPath('message', 'Server outlet tidak dikenali. Hubungi IT untuk token baru.');
        $this->assertTrue(DB::table('audit_logs')->where('action', 'sync_token_revoked')->exists());
        $this->assertTrue(DB::table('audit_logs')->where('action', 'sync_auth_failed')->exists());
        $this->postJson('/api/sync/ws-auth', ['socket_id' => '1.1', 'channel_name' => 'private-outlet.'.$o->id], ['X-Outlet-Key' => $key])->assertStatus(401);
    }

    public function test_14_foreign_outlet_data_is_rejected_and_channel_auth_is_scoped(): void
    {
        [$k1, $key1] = $this->outlet('K1');
        [$k2] = $this->outlet('K2');
        $res = $this->push($key1, [$this->patientRec($k2)])->assertOk();
        $this->assertSame('rejected', $res->json('acks.0.status'));
        $this->assertSame('Data bukan milik outlet ini dan ditolak.', $res->json('acks.0.error'));
        $this->assertSame(0, DB::table('patients')->count());
        config(['reverb.apps.apps.0.key' => 'k', 'reverb.apps.apps.0.secret' => 's']);
        $this->postJson('/api/sync/ws-auth', ['socket_id' => '1.1', 'channel_name' => 'private-outlet.'.$k2->id], ['X-Outlet-Key' => $key1])->assertForbidden();
        $ok = $this->postJson('/api/sync/ws-auth', ['socket_id' => '1.1', 'channel_name' => 'private-outlet.'.$k1->id], ['X-Outlet-Key' => $key1])->assertOk();
        $this->assertSame('k:'.hash_hmac('sha256', '1.1:private-outlet.'.$k1->id, 's'), $ok->json('auth'));
    }

    public function test_15_attachment_missing_chunk_is_requested_and_record_waits(): void
    {
        [$o, $key] = $this->outlet('K1');
        $content = random_bytes(600 * 1024);   // 3 bagian @256 KB
        $fileId = (string) Str::uuid();
        $parts = FileChunks::split($fileId, 'hasil-lab.pdf', $content, 'application/pdf');
        $this->assertCount(3, $parts);
        $rec = $this->patientRec($o, ['_files' => [['file_id' => $fileId, 'name' => 'hasil-lab.pdf']]]);
        $this->push($key, [$rec])->assertJsonPath('acks.0.status', 'deferred');
        $this->postJson('/api/sync/chunk', $parts[0], ['X-Outlet-Key' => $key])->assertOk();
        $res = $this->postJson('/api/sync/chunk', $parts[2], ['X-Outlet-Key' => $key])->assertOk();
        $this->assertSame([1], $res->json('missing'));   // cloud hanya meminta bagian yang hilang
        $this->assertFalse(DB::table('patients')->where('id', $rec['entity_id'])->exists());
        $this->postJson('/api/sync/chunk', $parts[1], ['X-Outlet-Key' => $key])->assertOk()->assertJsonPath('complete', true);
        $this->assertSame('applied', DB::table('sync_inbox')->where('entity_id', $rec['entity_id'])->value('status'));
        $this->assertTrue(DB::table('patients')->where('id', $rec['entity_id'])->exists());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        FileChunks::split('v', 'video.mp4', 'x', 'video/mp4');
    }

    public function test_16_recovery_continues_numbers_and_pulls_own_transactions(): void
    {
        [$o, $key] = $this->outlet('K2');
        [$p, $v, $i] = $this->chain($o);
        $i['payload']['number'] = DocNumber::prefix('INV', 'K2').'0007';
        $this->push($key, [$p, $v, $i])->assertOk();
        $rows = $this->getJson('/api/sync/recover?table=invoices', ['X-Outlet-Key' => $key])->assertOk()->json('rows');
        $this->assertSame($i['entity_id'], $rows[0]['id']);
        // Setelah data ditarik kembali, nomor tagihan berikutnya melanjutkan dari nomor tertinggi.
        config(['erp.mode' => 'local']);
        $this->assertSame(DocNumber::prefix('INV', 'K2').'0008', DocNumber::next('INV', $o->id, 'invoices', 'number'));
        $this->getJson('/api/sync/recover?table=payables', ['X-Outlet-Key' => $key])->assertStatus(422);
    }

    public function test_17_six_hours_without_sync_warns_it_admin_outlet_and_finance(): void
    {
        [$o] = $this->outlet('K1');
        [$other] = $this->outlet('K2');
        $o->forceFill(['last_push_at' => now()->subHours(7), 'last_seen_at' => now()->subHours(7)])->save();
        $other->forceFill(['last_push_at' => now(), 'last_seen_at' => now()])->save();
        $it = User::factory()->create(['role' => 'it']);
        $this->actingAs($it)->get(route('sync.monitor'))->assertOk()->assertSee('Lebih dari 6 jam tanpa sinkron.')->assertSee('Offline');
        $admin = User::factory()->create(['role' => 'outlet_admin', 'outlet_id' => $o->id]);
        $this->assertNotEmpty(\App\Core\Sync\SyncMonitor::warningsFor($admin));
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('data-sync-warning', false);
        $finance = User::factory()->create(['role' => 'finance']);
        $this->assertSame(['Klinik K1: Lebih dari 6 jam tanpa sinkron.'], \App\Core\Sync\SyncMonitor::warningsFor($finance));
        $adminOther = User::factory()->create(['role' => 'outlet_admin', 'outlet_id' => $other->id]);
        $this->assertSame([], \App\Core\Sync\SyncMonitor::warningsFor($adminOther));
        $this->actingAs(User::factory()->create(['role' => 'registration']))->get(route('sync.monitor'))->assertForbidden();
    }

    public function test_seq_gap_requests_resend(): void
    {
        [$o, $key] = $this->outlet('K1');
        $a = $this->patientRec($o) + ['seq' => 1];
        $c = $this->patientRec($o) + ['seq' => 3];
        $res = $this->push($key, [$a, $c])->assertOk();
        $this->assertSame([2], $res->json('missing_seq'));
        $this->assertSame(1, (int) DB::table('outlet_sync_state')->where('outlet_id', $o->id)->value('last_seq'));
        DB::table('sync_outbox')->insert(['entity' => 'patients', 'entity_id' => 'x', 'version' => 1, 'payload' => '{}', 'status' => 'sent', 'seq' => 2, 'priority' => 2, 'created_at' => now(), 'updated_at' => now()]);
        Outbox::applyAcks([], [2]);
        $this->assertSame('pending', DB::table('sync_outbox')->where('seq', 2)->value('status'));
    }

    public function test_cloud_owned_master_changes_from_outlet_fail(): void
    {
        [$o, $key] = $this->outlet('K1');
        $res = $this->push($key, [['entity' => 'tariffs', 'entity_id' => 't1', 'version' => 9, 'payload' => ['id' => 't1', 'price' => 1]]]);
        $this->assertSame('failed', $res->json('acks.0.status'));
        $this->assertTrue(DB::table('audit_logs')->where('action', 'sync_rejected_owner')->exists());
    }
}
