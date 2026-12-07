<?php

namespace Tests\Feature;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutletTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => 'owner']);
    }

    private function payload(array $over = []): array
    {
        return array_merge(['name' => 'Klinik A', 'code' => 'KA-01', 'classification' => 'pratama', 'services' => ['rawat_jalan', 'rawat_inap'], 'payers' => ['umum']], $over);
    }

    public function test_login_page_and_guard(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_owner_creates_outlet_and_gets_token_once(): void
    {
        $res = $this->actingAs($this->owner())->post('/outlets', $this->payload());
        $outlet = Outlet::firstOrFail();
        $res->assertRedirect(route('outlets.show', $outlet))->assertSessionHas('token');
        $this->assertSame('pending', $outlet->status);
        $this->assertNotNull($outlet->activation_token_hash);
    }

    public function test_dependency_validation_blocks_invalid_services(): void
    {
        $this->actingAs($this->owner())->post('/outlets', $this->payload(['services' => ['rawat_inap']]))->assertSessionHasErrors('services');
        $this->assertSame(0, Outlet::count());
    }

    public function test_registration_cannot_manage_outlets(): void
    {
        $u = User::factory()->create(['role' => 'registration']);
        $this->actingAs($u)->get('/outlets')->assertForbidden();
    }

    public function test_activation_token_is_single_use(): void
    {
        $res = $this->actingAs($this->owner())->post('/outlets', $this->payload());
        $token = $res->getSession()->get('token');

        $ok = $this->postJson('/api/outlet/activate', ['token' => $token])->assertOk()->assertJsonStructure(['sync_key', 'outlet' => ['id', 'services']]);
        $this->assertSame('active', Outlet::firstOrFail()->status);
        $this->assertNull(Outlet::firstOrFail()->activation_token_hash);

        $this->postJson('/api/outlet/activate', ['token' => $token])->assertStatus(422);
        $this->postJson('/api/outlet/activate', ['token' => 'salah'])->assertStatus(422);
    }

    public function test_p14_replayed_void_sync_record_does_not_duplicate_cloud_inbox(): void
    {
        $token = $this->actingAs($this->owner())->post('/outlets', $this->payload())->getSession()->get('token');
        $key = $this->postJson('/api/outlet/activate', ['token' => $token])->json('sync_key');

        $body = ['records' => [['entity' => 'invoices', 'entity_id' => 'invoice-void-demo', 'version' => 2, 'payload' => ['id' => 'invoice-void-demo', 'status' => 'void']]]];
        $this->postJson('/api/sync/push', $body)->assertStatus(401);
        $this->postJson('/api/sync/push', $body, ['X-Outlet-Key' => $key])->assertOk();
        $this->postJson('/api/sync/push', $body, ['X-Outlet-Key' => $key])->assertOk();
        $this->assertDatabaseCount('sync_inbox', 1);
    }

    public function test_finished_encounter_creates_satusehat_submission(): void
    {
        $token = $this->actingAs($this->owner())->post('/outlets', $this->payload())->getSession()->get('token');
        $key = $this->postJson('/api/outlet/activate', ['token' => $token])->json('sync_key');

        \Illuminate\Support\Facades\Queue::fake();
        $this->postJson('/api/sync/push', ['records' => [['entity' => 'encounters', 'entity_id' => 'e1', 'version' => 1, 'payload' => ['id' => 'e1', 'status' => 'finished']]]], ['X-Outlet-Key' => $key])->assertOk();
        $this->assertDatabaseHas('satusehat_submissions', ['source_id' => 'e1', 'status' => 'PENDING']);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Modules\Satusehat\Jobs\SubmitToSatusehat::class);
    }

    public function test_public_booking_only_lists_outlets_with_booking_service(): void
    {
        Outlet::create(['code' => 'A', 'name' => 'Cabang Booking', 'classification' => 'pratama', 'services' => ['rawat_jalan', 'booking_online'], 'status' => 'active']);
        Outlet::create(['code' => 'B', 'name' => 'Cabang Tanpa', 'classification' => 'pratama', 'services' => ['rawat_jalan'], 'status' => 'active']);

        $this->get('/booking')->assertOk()->assertSee('Cabang Booking')->assertDontSee('Cabang Tanpa');
    }

    public function test_deactivate_keeps_record(): void
    {
        $this->actingAs($this->owner())->post('/outlets', $this->payload());
        $o = Outlet::firstOrFail();
        $this->actingAs($this->owner())->post(route('outlets.deactivate', $o))->assertRedirect();
        $this->assertSame('inactive', $o->fresh()->status);
        $this->assertDatabaseCount('outlets', 1);
    }
}
