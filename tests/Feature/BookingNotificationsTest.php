<?php

namespace Tests\Feature;

use App\Core\Sync\BookingNotificationSync;
use App\Models\User;
use Tests\LocalTestCase;
use Illuminate\Support\Facades\Http;

class BookingNotificationsTest extends LocalTestCase
{
    private function registrationUser(): User
    {
        return User::create(['name' => 'Petugas Pendaftaran', 'email' => 'pendaftaran.notif@test', 'password' => 'password', 'role' => 'registration', 'account_type' => 'OUTLET', 'outlet_id' => $this->outlet->id, 'is_active' => true]);
    }

    private function cloudBooking(array $overrides = []): array
    {
        return array_replace([
            'id' => 'b4764f09-cac1-4cac-a6b9-5ffdf1972a18', 'outlet_id' => $this->outlet->id, 'phone' => '081200000001',
            'booking_code' => 'BK-AB12CD34', 'patient_name' => 'Ayu Permata', 'poli' => 'umum',
            'doctor_name' => 'dr. Andi Pratama', 'visit_date' => today()->toDateString(),
            'visit_time' => '09:30', 'service' => 'rawat_jalan', 'status' => 'dipesan', 'version' => 1,
            'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString(),
        ], $overrides);
    }

    public function test_new_cloud_booking_creates_one_notification_for_registration_role(): void
    {
        $recipient = $this->registrationUser();
        BookingNotificationSync::notify($this->cloudBooking(), $this->outlet->id, true);

        $this->assertDatabaseHas('booking_notifications', ['user_id' => $recipient->id, 'booking_code' => 'BK-AB12CD34', 'is_read' => false]);
        $this->assertSame(1, \DB::table('booking_notifications')->where('user_id', $recipient->id)->count());
    }

    public function test_sync_pull_creates_notification_when_booking_first_arrives_from_cloud(): void
    {
        $recipient = $this->registrationUser();
        $booking = $this->cloudBooking();
        $this->outlet->update(['sync_key' => 'notification-sync-key']);
        config(['erp.cloud_url' => 'https://cloud.example.test']);
        Http::fake(['https://cloud.example.test/api/sync/pull*' => Http::response(['tables' => ['bookings' => [$booking]]], 200)]);

        $this->artisan('erp:sync-pull')->assertExitCode(0);

        $this->assertDatabaseHas('bookings', ['id' => $booking['id'], 'booking_code' => $booking['booking_code']]);
        $this->assertDatabaseHas('booking_notifications', ['user_id' => $recipient->id, 'booking_id' => $booking['id'], 'is_read' => false]);
    }

    public function test_reapplying_same_cloud_booking_does_not_duplicate_or_reset_read_notification(): void
    {
        $recipient = $this->registrationUser();
        $booking = $this->cloudBooking();
        BookingNotificationSync::notify($booking, $this->outlet->id, true);
        $notification = \DB::table('booking_notifications')->where('user_id', $recipient->id)->first();
        \DB::table('booking_notifications')->where('id', $notification->id)->update(['is_read' => true]);

        BookingNotificationSync::notify($booking, $this->outlet->id, false);

        $this->assertSame(1, \DB::table('booking_notifications')->where('user_id', $recipient->id)->count());
        $this->assertDatabaseHas('booking_notifications', ['id' => $notification->id, 'is_read' => true]);
    }

    public function test_updated_cloud_booking_updates_same_notification_and_marks_unread(): void
    {
        $recipient = $this->registrationUser();
        $booking = $this->cloudBooking();
        BookingNotificationSync::notify($booking, $this->outlet->id, true);
        $notification = \DB::table('booking_notifications')->where('user_id', $recipient->id)->first();
        \DB::table('booking_notifications')->where('id', $notification->id)->update(['is_read' => true]);

        BookingNotificationSync::notify(array_replace($booking, ['status' => 'batal', 'updated_at' => now()->addMinute()->toDateTimeString(), 'version' => 2]), $this->outlet->id, false);

        $this->assertSame(1, \DB::table('booking_notifications')->where('user_id', $recipient->id)->count());
        $this->assertDatabaseHas('booking_notifications', ['id' => $notification->id, 'booking_status' => 'batal', 'is_read' => false]);
    }

    public function test_registration_can_open_booking_and_notification_becomes_read(): void
    {
        $recipient = $this->registrationUser();
        BookingNotificationSync::notify($this->cloudBooking(), $this->outlet->id, true);
        $notification = \DB::table('booking_notifications')->where('user_id', $recipient->id)->first();

        $this->actingAs($recipient)->get('/booking-desk/notifications/'.$notification->id.'/open')
            ->assertRedirect('/booking-desk?q=BK-AB12CD34');
        $this->assertDatabaseHas('booking_notifications', ['id' => $notification->id, 'is_read' => true]);
    }

    public function test_notification_feed_shows_booking_fields_and_unread_count(): void
    {
        $recipient = $this->registrationUser();
        BookingNotificationSync::notify($this->cloudBooking(), $this->outlet->id, true);

        $this->actingAs($recipient)->getJson('/booking-desk/notifications')->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.booking_code', 'BK-AB12CD34')
            ->assertJsonPath('notifications.0.patient_name', 'Ayu Permata')
            ->assertJsonPath('notifications.0.poli', 'Poli Umum')
            ->assertJsonPath('notifications.0.doctor', 'dr. Andi Pratama');
    }

    public function test_booking_page_contains_notification_bell_and_sidebar_badge(): void
    {
        $recipient = $this->registrationUser();

        $this->actingAs($recipient)->get('/booking-desk')->assertOk()
            ->assertSee('data-booking-notifications', false)
            ->assertSee('data-booking-sidebar-badge', false)
            ->assertSee('Suara: aktif');
    }

    public function test_only_registration_receives_booking_notifications_and_outlet_admin_can_manage_them(): void
    {
        $recipient = $this->registrationUser();
        $admin = User::create(['name' => 'Admin Outlet', 'email' => 'admin.outlet.notif@test', 'password' => 'password', 'role' => 'outlet_admin', 'account_type' => 'OUTLET', 'outlet_id' => $this->outlet->id, 'is_active' => true]);
        BookingNotificationSync::notify($this->cloudBooking(), $this->outlet->id, true);
        $notification = \DB::table('booking_notifications')->where('user_id', $recipient->id)->first();

        $this->assertSame(0, \DB::table('booking_notifications')->where('user_id', $admin->id)->count());
        $this->actingAs($admin)->delete('/booking-desk/notifications/'.$notification->id)->assertRedirect();
        $this->assertDatabaseMissing('booking_notifications', ['id' => $notification->id]);
    }

    public function test_old_frontdesk_role_is_replaced_by_registration_role(): void
    {
        $this->assertArrayNotHasKey('frontdesk', config('rbac.roles'));
        $this->assertArrayHasKey('registration', config('rbac.roles'));
        $this->assertContains('registration.view', config('rbac.roles.registration'));
        $this->assertContains('booking.view', config('rbac.roles.registration'));
    }
}
