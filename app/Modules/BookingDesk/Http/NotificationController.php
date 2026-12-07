<?php

namespace App\Modules\BookingDesk\Http;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    private function assertCanManage(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['registration', 'outlet_admin'], true), 403);
    }

    private function visible(Request $request)
    {
        $query = DB::table('booking_notifications')->whereNull('archived_at');
        if ($request->user()->role === 'outlet_admin') {
            return $query->where('outlet_id', $request->user()->outlet_id);
        }

        return $query->where('user_id', $request->user()->id)->where('outlet_id', $request->user()->outlet_id);
    }

    public function index(Request $request)
    {
        $this->assertCanManage($request);
        $query = $this->visible($request);
        $unread = (clone $query)->where('is_read', false)->count();
        $items = $query->orderByDesc('updated_at')->limit(30)->get()->map(fn ($item) => [
            'id' => $item->id,
            'booking_code' => $item->booking_code,
            'patient_name' => $item->patient_name,
            'poli' => config("erp.polis.{$item->poli}.label", $item->poli),
            'doctor' => $item->doctor_name,
            'visit_date' => $item->visit_date,
            'visit_time' => $item->visit_time,
            'status' => $item->booking_status,
            'is_read' => (bool) $item->is_read,
            'updated_at' => $item->updated_at,
            'open_url' => route('bookingdesk.notifications.open', $item->id),
        ]);

        return response()->json(['unread_count' => $unread, 'notifications' => $items])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function open(Request $request, int $notification)
    {
        $this->assertCanManage($request);
        $item = $this->visible($request)->where('id', $notification)->firstOrFail();
        DB::table('booking_notifications')->where('id', $item->id)->update(['is_read' => true, 'updated_at' => now()]);

        return redirect()->route('bookingdesk.index', ['q' => $item->booking_code]);
    }

    public function archive(Request $request, int $notification)
    {
        $this->assertCanManage($request);
        $item = $this->visible($request)->where('id', $notification)->firstOrFail();
        DB::table('booking_notifications')->where('id', $item->id)->update(['archived_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Notifikasi booking diarsipkan.');
    }

    public function destroy(Request $request, int $notification)
    {
        $this->assertCanManage($request);
        $item = $this->visible($request)->where('id', $notification)->firstOrFail();
        DB::table('booking_notifications')->where('id', $item->id)->delete();

        return back()->with('status', 'Notifikasi booking dihapus.');
    }
}
