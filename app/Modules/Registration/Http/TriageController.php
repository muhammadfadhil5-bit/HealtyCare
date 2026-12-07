<?php

namespace App\Modules\Registration\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\StageQueue;
use App\Models\QueueEntry;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** K03 + K06: Antrian Triase (Panggil, Panggil Ulang, Lewati, Mulai Periksa) dan Form Triase. */
class TriageController extends Controller
{
    public function index(Request $request)
    {
        return view('registration::triage.index', [
            'entries' => StageQueue::today('triage'),
            'rooms' => $this->rooms(),
            'room' => $request->session()->get('triage.room', $this->rooms()[0]),
            'polis' => CurrentOutlet::polis(),
            'doneToday' => QueueEntry::where('outlet_id', CurrentOutlet::id())->where('stage', 'triage')->whereDate('queue_date', today())->where('status', 'done')->count(),
        ]);
    }

    public function callNext(Request $request)
    {
        $room = $this->room($request);
        $entry = StageQueue::callNext('triage', $room, auth()->id());
        if ($request->ajax()) {
            return $this->called($entry);
        }

        return back()->with('status', $entry ? "Memanggil {$entry->queue_code} ke $room." : 'Tidak ada pasien yang menunggu triase.');
    }

    public function call(Request $request, QueueEntry $entry)
    {
        $this->own($entry);
        $room = $this->room($request);
        $entry = StageQueue::call($entry, $room, auth()->id());
        if ($request->ajax()) {
            return $this->called($entry);
        }

        return back()->with('status', "Memanggil {$entry->queue_code} ke $room.");
    }

    public function recall(Request $request, QueueEntry $entry)
    {
        $this->own($entry);
        $entry = StageQueue::recall($entry, auth()->id());
        if ($request->ajax()) {
            return $this->called($entry);
        }

        return back()->with('status', "Panggilan {$entry->queue_code} diulang.");
    }

    public function skip(QueueEntry $entry)
    {
        $this->own($entry);
        StageQueue::skip($entry);

        return back()->with('status', "{$entry->queue_code} dilewati dan dipindah ke paling bawah antrian.");
    }

    /** Mulai Periksa: antrian Dipanggil → Dilayani, kunjungan → Sedang triase, form triase terbuka. */
    public function start(QueueEntry $entry)
    {
        $this->own($entry);
        DB::transaction(function () use ($entry) {
            StageQueue::startServing($entry);
            Visit::whereKey($entry->visit_id)->lockForUpdate()->firstOrFail()->update(['status' => 'in_triage']);
        });

        return redirect()->route('triage.form', $entry);
    }

    public function form(QueueEntry $entry)
    {
        $this->own($entry);
        abort_unless($entry->status === 'serving', 409, 'Klik Mulai Periksa sebelum mengisi form triase.');
        $entry->load('visit.patient', 'visit.doctor');

        // Spec Rekam Medis 6.5: ringkasan untuk perawat (alergi, diagnosa terakhir, obat terakhir), tanpa tautan ke detail.
        $last = \App\Core\Emr\MedicalHistory::query($entry->visit->patient, $entry->visit_id)->get()->first(fn ($v) => \App\Core\Emr\MedicalHistory::locked($v));

        return view('registration::triage.form', ['entry' => $entry, 'visit' => $entry->visit, 'polis' => CurrentOutlet::polis(),
            'lastVisit' => $last ? \App\Core\Emr\MedicalHistory::entry($last, collect()) : null]);
    }

    /** Selesai Triase: data tersimpan, kunjungan → Menunggu dokter, masuk Antrian Dokter dengan nomor yang sama. */
    public function finish(Request $request, QueueEntry $entry)
    {
        $this->own($entry);
        $data = $request->validate([
            'complaint' => 'required|string|max:500',
            'td' => 'nullable|string|max:10', 'nadi' => 'nullable|integer|between:20,250', 'rr' => 'nullable|integer|between:5,80',
            'suhu' => 'nullable|numeric|between:30,45', 'spo2' => 'nullable|integer|between:50,100',
            'bb' => 'nullable|numeric|between:0.5,300', 'tb' => 'nullable|numeric|between:30,250',
            'notes' => 'nullable|string|max:500',
        ], [
            'complaint.required' => 'Keluhan utama wajib diisi.',
            'td.max' => 'TD ditulis seperti 120/80.',
            'between' => ':attribute harus antara :min dan :max.',
            'integer' => ':attribute harus angka bulat.',
            'numeric' => ':attribute harus angka (pakai titik untuk desimal, mis. 36.5).',
        ], self::VITAL_LABELS);

        DB::transaction(function () use ($entry, $data) {
            StageQueue::finish($entry);
            $visit = Visit::whereKey($entry->visit_id)->lockForUpdate()->firstOrFail();
            abort_unless($visit->status === 'in_triage', 409, 'Kunjungan tidak sedang triase.');
            $visit->update([
                'status' => 'registered',
                'complaint' => $data['complaint'],
                'triage_data' => array_filter($data, fn ($v) => $v !== null && $v !== '') + ['nurse_id' => auth()->id(), 'nurse_name' => auth()->user()->name, 'at' => now()->toIso8601String()],
            ]);
            StageQueue::enqueue($visit, 'doctor');
        });

        return redirect()->route('triage.index')->with('status', "Triase {$entry->queue_code} selesai. Pasien masuk Antrian Dokter dengan nomor yang sama.");
    }

    /** Nama kolom di pesan kesalahan form triase. */
    public const VITAL_LABELS = [
        'complaint' => 'Keluhan utama', 'td' => 'TD', 'nadi' => 'Nadi', 'rr' => 'RR (napas)', 'suhu' => 'Suhu',
        'spo2' => 'SpO₂', 'bb' => 'BB', 'tb' => 'TB', 'notes' => 'Catatan perawat',
    ];

    private function own(QueueEntry $entry): void
    {
        abort_unless($entry->outlet_id === CurrentOutlet::id() && $entry->stage === 'triage', 404);
    }

    private function rooms(): array
    {
        return config('erp.triage_rooms', ['Ruang Triase 1']);
    }

    private function room(Request $request): string
    {
        $room = $request->validate(['room' => 'nullable|string|max:60'])['room'] ?? $request->session()->get('triage.room', $this->rooms()[0]);
        abort_unless(in_array($room, $this->rooms(), true), 422, 'Ruang triase tidak dikenal.');
        $request->session()->put('triage.room', $room);

        return $room;
    }

    /** Jawaban untuk Panggil via fetch: halaman perawat membacakan nomor dan ruang yang benar-benar dipanggil. */
    private function called(?QueueEntry $entry)
    {
        return response()->json($entry ? ['code' => $entry->queue_code, 'room' => $entry->room, 'key' => $entry->id.':'.$entry->call_count] : ['code' => null]);
    }
}
