<?php

namespace Tests\Feature;

use App\Models\Patient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalTestCase;

/** Spec Sinkronisasi WebSocket: sisi server lokal. */
class SinkronisasiLocalTest extends LocalTestCase
{
    public function test_outbox_rows_carry_seq_priority_and_parent(): void
    {
        $p = Patient::create(['outlet_id' => $this->outlet->id, 'mrn' => 'KP-01-000001', 'name' => 'Budi', 'birth_date' => '1990-01-01', 'sex' => 'L']);
        $row = DB::table('sync_outbox')->where('entity', 'patients')->where('entity_id', $p->id)->first();
        $this->assertSame(2, (int) $row->priority);
        $this->assertNotNull($row->seq);
        $this->assertSame('invoices:abc', \App\Core\Sync\SyncRules::dependsOn('payments', ['invoice_id' => 'abc']));
        $this->assertSame(1, \App\Core\Sync\SyncRules::priority('payments'));
    }

    public function test_sidebar_shows_periodic_or_realtime_and_push_applies_acks(): void
    {
        config(['erp.cloud_url' => 'https://cloud.test']);
        $this->outlet->forceFill(['sync_key' => 'kunci'])->save();
        Http::fake(['cloud.test/api/sync/ping' => Http::response(['ok' => true]), 'cloud.test/api/sync/push' => fn ($req) => Http::response(['acks' => collect($req['records'])->map(fn ($r) => $r + ['status' => 'applied'])->all(), 'missing_seq' => []])]);
        $status = app(\App\Core\Sync\ConnectionStatus::class)->forSidebar();
        $this->assertSame('Online (berkala)', $status['label']);
        Cache::put('erp.ws-connected.'.$this->outlet->id, true, 60);
        $this->assertSame('Online (realtime)', app(\App\Core\Sync\ConnectionStatus::class)->forSidebar()['label']);
        Cache::forget('erp.ws-connected.'.$this->outlet->id);

        Patient::create(['outlet_id' => $this->outlet->id, 'mrn' => 'KP-01-000002', 'name' => 'Ani', 'birth_date' => '1990-01-01', 'sex' => 'P']);
        $this->artisan('erp:sync-push')->assertSuccessful();
        $this->assertSame(0, DB::table('sync_outbox')->where('status', 'pending')->count());
    }

    public function test_duplicates_page_needs_connection_to_cloud(): void
    {
        config(['erp.cloud_url' => 'https://cloud.test']);
        Http::fake(['*' => Http::response([], 500)]);
        $this->asRole('registration')->get(route('patients.duplicates'))->assertOk()->assertSee('Fitur ini hanya bisa digunakan saat terhubung ke pusat.');
    }

    public function test_new_numbers_use_outlet_code(): void
    {
        $this->assertSame('KW-KP-01-'.now()->format('ym').'-0001', \App\Core\Sync\DocNumber::next('KW', $this->outlet->id, 'payments', 'receipt_no'));
    }
}
