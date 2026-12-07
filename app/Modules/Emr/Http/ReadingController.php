<?php

namespace App\Modules\Emr\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Models\RadOrder;
use App\Modules\Laboratory\Http\LabController;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/** Bacaan radiologi oleh dokter pengirim (Spec Laboratorium dan Radiologi R8, R9). */
class ReadingController extends Controller
{
    public static function pending(int $doctorId)
    {
        return RadOrder::with('visit.patient')->where('outlet_id', CurrentOutlet::id())
            ->where('doctor_id', $doctorId)->where('status', 'awaiting_reading')->orderBy('ready_at')->get();
    }

    public function show(Request $request, RadOrder $order)
    {
        $this->own($request, $order);
        abort_unless(in_array($order->status, ['awaiting_reading', 'done'], true), 404);

        return view('emr::readings.show', ['o' => $order->load('visit.patient', 'visit.consultation')]);
    }

    public function store(Request $request, RadOrder $order)
    {
        $this->own($request, $order);
        abort_unless($order->status === 'awaiting_reading', 422);
        [$findings, $impression] = $this->texts($request);
        $order->update(['findings' => $findings, 'impression' => $impression, 'read_at' => now(), 'read_by_name' => $request->user()->name, 'status' => 'done']);
        LabController::audit($order->visit, 'radiology_read', ['order' => $order->id]);

        return redirect()->route('emr.index')->with('status', 'Bacaan '.$order->exam_name.' tersimpan.');
    }

    public function correct(Request $request, RadOrder $order)
    {
        $this->own($request, $order);
        abort_unless($order->status === 'done', 422);
        $reason = trim((string) $request->input('reason'));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan koreksi.']);
        }
        [$findings, $impression] = $this->texts($request);
        $versions = $order->versions ?? [];
        $versions[] = ['findings' => $order->findings, 'impression' => $order->impression, 'by' => $order->read_by_name, 'at' => $order->read_at?->toIso8601String(), 'reason' => $reason, 'corrected_by' => $request->user()->name, 'corrected_at' => now()->toIso8601String()];
        $order->update(['findings' => $findings, 'impression' => $impression, 'read_at' => now(), 'read_by_name' => $request->user()->name, 'corrected' => true, 'versions' => $versions]);
        LabController::audit($order->visit, 'radiology_corrected', ['order' => $order->id, 'reason' => $reason]);

        return back()->with('status', 'Bacaan dikoreksi.');
    }

    private function texts(Request $request): array
    {
        $f = trim((string) $request->input('findings'));
        $i = trim((string) $request->input('impression'));
        if ($f === '' || $i === '') {
            throw ValidationException::withMessages(['findings' => 'Isi Temuan dan Kesan sebelum menyimpan bacaan.']);
        }

        return [$f, $i];
    }

    private function own(Request $request, RadOrder $order): void
    {
        abort_unless($order->outlet_id === CurrentOutlet::id() && (int) $order->doctor_id === (int) $request->user()->id, 403);
    }
}
