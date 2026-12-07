<?php

namespace App\Modules\Radiology\Http;

use App\Core\Lab\SupportOrders;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\StageQueue;
use App\Models\QueueEntry;
use App\Models\RadOrder;
use App\Models\Visit;
use App\Modules\Laboratory\Http\LabController;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** K16 Radiologi: radiografer (Spec Laboratorium dan Radiologi 5.1, 5.3, 6.2 R3–R7). */
class RadiologyController extends Controller
{
    private const ACTIVE = ['awaiting_payment', 'awaiting_exam', 'scheduled', 'in_exam'];

    public function index(Request $request)
    {
        $tab = in_array($request->query('f'), ['bacaan', 'selesai'], true) ? $request->query('f') : '';
        $orders = RadOrder::with('visit.patient')->where('outlet_id', CurrentOutlet::id())
            ->when($tab === '', fn ($q) => $q->whereIn('status', self::ACTIVE))
            ->when($tab === 'bacaan', fn ($q) => $q->where('status', 'awaiting_reading'))
            ->when($tab === 'selesai', fn ($q) => $q->where('status', 'done')->whereDate('read_at', today()))
            ->get()->groupBy('visit_id');
        $entries = QueueEntry::where('stage', 'rad')->whereIn('visit_id', $orders->keys())->whereIn('status', QueueEntry::ACTIVE)->get()->keyBy('visit_id');
        $rows = $orders->map(fn ($os) => ['visit' => $os->first()->visit, 'orders' => $os, 'entry' => $entries[$os->first()->visit_id] ?? null])
            ->sortBy(fn ($r) => [$r['orders']->contains('status', 'awaiting_payment') ? 1 : 0, $r['orders']->min('ready_at') ?? $r['orders']->min('created_at')])->values();

        return view('radiology::index', ['rows' => $rows, 'tab' => $tab]);
    }

    public function callNext(Request $request)
    {
        $entry = StageQueue::callNext('rad', SupportOrders::ROOM['rad'], $request->user()->id);

        return back()->with('status', $entry ? "Memanggil {$entry->queue_code} ke Radiologi." : 'Tidak ada pasien menunggu di Antrian Radiologi.');
    }

    public function call(Request $request, QueueEntry $entry)
    {
        $this->entry($entry);
        StageQueue::call($entry, SupportOrders::ROOM['rad'], $request->user()->id);

        return back()->with('status', "Memanggil {$entry->queue_code} ke Radiologi.");
    }

    public function recall(Request $request, QueueEntry $entry)
    {
        $this->entry($entry);
        StageQueue::recall($entry, $request->user()->id);

        return back()->with('status', "Panggilan {$entry->queue_code} diulang.");
    }

    public function skip(QueueEntry $entry)
    {
        $this->entry($entry);
        StageQueue::skip($entry);

        return back()->with('status', "{$entry->queue_code} dilewati dan dipindah ke paling bawah Antrian Radiologi.");
    }

    public function show(RadOrder $order)
    {
        $this->own($order);
        LabController::audit($order->visit, 'radiology_opened');

        return view('radiology::show', ['o' => $order->load('visit.patient', 'visit.consultation')]);
    }

    /** R3 Jadwalkan: bila tidak dikerjakan hari itu. */
    public function schedule(Request $request, RadOrder $order)
    {
        $this->own($order);
        $this->notUnpaid($order);
        abort_unless(in_array($order->status, ['awaiting_exam', 'scheduled'], true), 409, 'Jadwal hanya bisa diatur sebelum Mulai Pemeriksaan.');
        $d = $request->validate(['scheduled_at' => 'required|date|after:now'], ['scheduled_at.required' => 'Isi tanggal dan jam pemeriksaan.', 'scheduled_at.after' => 'Jadwal harus setelah waktu sekarang.']);
        $order->update(['status' => 'scheduled', 'scheduled_at' => $d['scheduled_at']]);
        SupportOrders::leaveQueue($order->visit, 'rad');

        return back()->with('status', 'Pemeriksaan dijadwalkan '.\Illuminate\Support\Carbon::parse($d['scheduled_at'])->format('d/m/Y H.i').'.');
    }

    /** R5 Mulai Pemeriksaan: wajib lunas/ditanggung dan konfirmasi identitas. */
    public function start(Request $request, RadOrder $order)
    {
        $this->own($order);
        $this->notUnpaid($order);
        if (! $request->boolean('identity_confirmed')) {
            throw ValidationException::withMessages(['identity_confirmed' => 'Konfirmasi nama dan tanggal lahir pasien sebelum melanjutkan.']);
        }
        abort_unless(in_array($order->status, ['awaiting_exam', 'scheduled'], true), 409, 'Pemeriksaan sudah dimulai.');
        $order->update(['status' => 'in_exam', 'started_at' => now(), 'started_by' => $request->user()->id, 'started_by_name' => $request->user()->name]);
        if (! RadOrder::where('visit_id', $order->visit_id)->whereIn('status', ['awaiting_exam'])->exists()) {
            SupportOrders::leaveQueue($order->visit, 'rad');
        }

        return back()->with('status', 'Pemeriksaan dimulai.');
    }

    /** R6 Unggah Gambar (tambah saja). PT-9: sementara JPG/PNG/PDF, maks. 10 MB per file. */
    public function upload(Request $request, RadOrder $order)
    {
        $this->own($order);
        abort_unless($order->status === 'in_exam', 409, 'Gambar diunggah setelah Mulai Pemeriksaan dan sebelum Gambar Siap.');
        $request->validate(['images' => 'required|array|min:1', 'images.*' => 'file|mimes:jpg,jpeg,png,pdf|max:10240'],
            ['images.required' => 'Pilih file gambar.', 'images.*.mimes' => 'Format gambar harus JPG, PNG, atau PDF.', 'images.*.max' => 'Ukuran file maksimal 10 MB.']);
        $images = $order->images ?? [];
        foreach ($request->file('images') as $file) {
            $images[] = ['path' => $file->store('radiology/'.$order->id, 'local'), 'name' => $file->getClientOriginalName(), 'at' => now()->toIso8601String(), 'by' => $request->user()->name];
        }
        $order->update(['images' => $images]);

        return back()->with('status', count($request->file('images')).' gambar diunggah.');
    }

    /** R7 Gambar Siap: minimal 1 gambar; order masuk daftar "Menunggu dibaca" dokter pengirim. */
    public function ready(RadOrder $order)
    {
        $this->own($order);
        abort_unless($order->status === 'in_exam', 409, 'Order belum diperiksa.');
        if (empty($order->images)) {
            throw ValidationException::withMessages(['images' => 'Unggah minimal satu gambar.']);
        }
        $order->update(['status' => 'awaiting_reading']);

        return redirect()->route('radiology.index')->with('status', "Gambar {$order->exam_name} siap dibaca {$order->doctor_name}.");
    }

    public function cancel(Request $request, RadOrder $order)
    {
        $this->own($order);
        $reason = trim((string) $request->input('reason'));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan pembatalan.']);
        }
        abort_unless(in_array($order->status, ['awaiting_payment', 'awaiting_exam', 'scheduled'], true), 409, 'Pemeriksaan yang sudah dimulai tidak bisa dibatalkan.');
        DB::transaction(function () use ($order, $reason) {
            $order->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
            $exam = \App\Models\Entity::for('rad_exams')->newQuery()->find($order->exam_id);
            $invoice = \App\Models\Invoice::where('visit_id', $order->visit_id)->first();
            if ($invoice && $invoice->status === 'open' && $exam && (float) $exam->price > 0) {
                \App\Core\Billing\BillingService::addItem($invoice, null, "Batal Radiologi: {$order->exam_name}", 1, -(float) $exam->price, 'tindakan', $exam->code);
            }
            if (! RadOrder::where('visit_id', $order->visit_id)->whereIn('status', ['awaiting_exam'])->exists()) {
                QueueEntry::where('visit_id', $order->visit_id)->where('stage', 'rad')->whereIn('status', QueueEntry::ACTIVE)->update(['status' => 'cancelled', 'updated_at' => now()]);
            }
        });

        return redirect()->route('radiology.index')->with('status', 'Order radiologi dibatalkan.');
    }

    /** Gambar hanya untuk radiografer dan dokter pengirim (bukan file publik). */
    public function image(RadOrder $order, int $i)
    {
        $u = auth()->user();
        abort_unless($order->outlet_id === CurrentOutlet::id(), 404);
        abort_unless($u->can('radiology.view') || ($u->role === 'doctor' && (int) $order->doctor_id === (int) $u->id), 403);
        $img = ($order->images ?? [])[$i] ?? abort(404);

        return Storage::disk('local')->response($img['path'], $img['name']);
    }

    public function print(RadOrder $order)
    {
        $u = auth()->user();
        abort_unless($order->outlet_id === CurrentOutlet::id(), 404);
        abort_unless($u->can('radiology.view') || ($u->role === 'doctor' && (int) $order->doctor_id === (int) $u->id), 403);
        abort_unless($order->status === 'done', 409, 'Bacaan belum disimpan.');

        return view('radiology::print', ['o' => $order->load('visit.patient'), 'outlet' => CurrentOutlet::get()]);
    }

    private function own(RadOrder $order): void
    {
        abort_unless($order->outlet_id === CurrentOutlet::id() && $order->status !== 'cancelled', 404);
    }

    private function notUnpaid(RadOrder $order): void
    {
        if ($order->status === 'awaiting_payment') {
            throw ValidationException::withMessages(['payment' => 'Order belum dibayar. Arahkan pasien ke kasir dulu.']);
        }
    }

    private function entry(QueueEntry $entry): void
    {
        abort_unless($entry->outlet_id === CurrentOutlet::id() && $entry->stage === 'rad', 404);
    }
}
