<?php

namespace App\Modules\Housekeeping\Http;

use App\Core\Inpatient\InpatientService;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class HousekeepingController extends Controller
{
    public function index()
    {
        $rooms = Entity::for('rooms')->newQuery()->where('is_active', true)->orderBy('code')->get();

        return view('housekeeping::index', ['rooms' => $rooms]);
    }

    public function update(Request $request, string $room, string $action)
    {
        abort_unless(in_array($request->user()->role, ['ward_nurse', 'nurse', 'outlet_admin', 'owner'], true) || $request->user()->can('rooms.cleaning.update'), 403, 'Status kamar diubah perawat rawat inap atau petugas housekeeping.');
        InpatientService::roomStatus($room, $action, $request->input('note'), $request->user());

        return back()->with('status', ['cleaned' => 'Kamar siap dipakai.', 'maintenance' => 'Kamar ditandai Perawatan; permintaan perbaikan dikirim ke GA.', 'maintenance_done' => 'Perawatan selesai; kamar perlu dibersihkan.'][$action]);
    }
}
