<?php

namespace App\Modules\Inpatient\Http;

use App\Core\Inpatient\InpatientService as IP;
use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\Admission;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\MedOrder;
use App\Models\Patient;
use App\Models\RoomClass;
use App\Models\RoomRequest;
use App\Models\Tariff;
use App\Models\WardStockRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;

/** Spec Rawat Inap dan Housekeeping (K14). */
class InpatientController extends Controller
{
    private const ACTIVE = ['admitted', 'discharge_ok', 'ready_checkout'];

    /** Pasien Rawat Inap. */
    public function index()
    {
        $list = Admission::with('patient', 'doctor')->where('outlet_id', CurrentOutlet::id())->whereIn('status', self::ACTIVE)->whereNotNull('checked_in_at')
            ->orderBy('room_code')->get();
        $list->each(fn ($a) => IP::accrue($a));

        return view('inpatient::index', ['list' => $list]);
    }

    public function requests()
    {
        $base = RoomRequest::with('patient', 'doctor', 'visit')->where('outlet_id', CurrentOutlet::id());

        return view('inpatient::requests', [
            'waiting' => (clone $base)->where('status', 'waiting')->oldest()->get(),
            'accepted' => (clone $base)->where('status', 'accepted')->oldest()->get(),
            'recent' => (clone $base)->whereIn('status', ['rejected', 'done'])->latest('decided_at')->limit(10)->get(),
            'ready' => Entity::for('rooms')->newQuery()->where('is_active', true)->where('status', 'available')->orderBy('class')->orderBy('code')->get(),
            'classes' => RoomClass::where('outlet_id', CurrentOutlet::id())->get()->keyBy('code'),
        ]);
    }

    public function accept(Request $request, RoomRequest $roomRequest)
    {
        $this->nurse();
        $this->own($roomRequest);
        $r = IP::accept($roomRequest, $request->input('room_id'), $request->user());
        $msg = $r->needsDepositBeforeCheckIn() && ! IP::depositSettled($r) ? ' Deposit belum dibayar: arahkan pasien/keluarga ke kasir sebelum check-in.' : '';

        return back()->with('status', 'Permintaan diterima, kamar disiapkan.'.$msg);
    }

    public function reject(Request $request, RoomRequest $roomRequest)
    {
        $this->nurse();
        $this->own($roomRequest);
        IP::reject($roomRequest, $request->input('reject_reason'), $request->user());

        return back()->with('status', 'Permintaan ditolak.'.($roomRequest->source === 'igd' ? ' Dokter IGD melihat alasannya dan bisa memilih Rujuk atau Observasi.' : ''));
    }

    public function checkIn(Request $request, RoomRequest $roomRequest)
    {
        $this->nurse();
        $this->own($roomRequest);
        $a = IP::checkIn($roomRequest, (array) $request->input('escorts', []), $request->user());

        return redirect()->route('inpatient.show', $a)->with('status', "Check-in selesai. Pasien dirawat di kamar {$a->room_code}.");
    }

    /** Denah/Daftar Kamar + master kelas. */
    public function rooms()
    {
        return view('inpatient::rooms', ['rooms' => Entity::for('rooms')->newQuery()->where('is_active', true)->orderBy('class')->orderBy('code')->get(),
            'classes' => RoomClass::where('outlet_id', CurrentOutlet::id())->get()->keyBy('code'),
            'occupants' => Admission::with('patient')->whereIn('status', self::ACTIVE)->get()->keyBy('room_id')]);
    }

    public function saveClasses(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['outlet_admin', 'admin', 'owner'], true), 403);
        foreach (IP::classes() as $code => $name) {
            $row = (array) $request->input("classes.$code", []);
            RoomClass::updateOrCreate(['outlet_id' => CurrentOutlet::id(), 'code' => $code], ['name' => $name, 'deposit' => (float) ($row['deposit'] ?? 0),
                'max_escorts' => max(0, (int) ($row['max_escorts'] ?? 1)), 'escort_fee' => (float) ($row['escort_fee'] ?? 0)]);
        }

        return back()->with('status', 'Master kelas kamar disimpan.');
    }

    public function show(Admission $admission)
    {
        $this->ownA($admission);
        IP::accrue($admission);
        $admission->refresh()->load('patient', 'doctor', 'progressNotes.author', 'medOrders.doctor', 'medOrders.administrations.nurse');
        $invoice = Invoice::with('items')->find($admission->invoice_id);
        $mods = app(\App\Core\Outlet\ModuleResolver::class);

        return view('inpatient::show', ['a' => $admission, 'invoice' => $invoice,
            'drugs' => Entity::for('items')->newQuery()->where('is_active', true)->where('category', 'obat')->orderBy('name')->get(['id', 'name', 'unit']),
            'nursing' => Tariff::where('is_active', true)->where('category', 'keperawatan')->orderBy('name')->get(),
            'procedures' => Tariff::where('is_active', true)->whereIn('category', ['tindakan', 'keperawatan'])->orderBy('name')->get(),
            'extras' => Tariff::where('is_active', true)->where('category', 'layanan_tambahan')->orderBy('name')->get(),
            'ready' => Entity::for('rooms')->newQuery()->where('is_active', true)->where('status', 'available')->orderBy('code')->get(),
            'labTests' => $mods->isEnabled('Laboratory') ? Entity::for('lab_tests')->newQuery()->where('is_active', true)->orderBy('name')->get() : collect(),
            'radExams' => $mods->isEnabled('Radiology') ? Entity::for('rad_exams')->newQuery()->where('is_active', true)->orderBy('name')->get() : collect(),
            'schedule' => IP::schedule(collect([$admission]), today()),
            'depositPaid' => IP::depositPaid($admission->invoice_id), 'depositNominal' => IP::depositNominal($admission)]);
    }

    public function note(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        abort_unless($request->user()->role === 'doctor' || in_array($request->user()->role, IP::NURSES, true), 403);
        IP::note($admission, $request->all(), $request->user());

        return back()->with('status', 'Catatan tersimpan.');
    }

    public function orderMed(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        $this->doctor();
        IP::orderMed($admission, $request->all(), $request->user());

        return back()->with('status', 'Instruksi obat tersimpan.');
    }

    public function stopMed(Request $request, MedOrder $medOrder)
    {
        $this->doctor();
        IP::stopMed($medOrder, $request->user());

        return back()->with('status', 'Obat dihentikan. Jadwal berikutnya tidak muncul lagi.');
    }

    public function give(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        $this->nurse();
        IP::give($admission, $request->input('item_id'), $request->input('scheduled_at'), $request->input('qty', 1), $request->user());

        return back()->with('status', 'Pemberian obat tercatat.');
    }

    public function procedure(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        abort_unless($request->user()->role === 'doctor' || in_array($request->user()->role, IP::NURSES, true), 403);
        IP::procedure($admission, $request->input('tariff_id'), $request->input('qty', 1), $request->user());

        return back()->with('status', 'Tindakan tercatat di folio.');
    }

    public function extra(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        $this->nurse();
        IP::extra($admission, $request->input('extra_tariff_id'), $request->input('qty', 1), $request->user());

        return back()->with('status', 'Layanan tambahan masuk folio.');
    }

    public function support(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        $this->doctor();
        IP::orderSupport($admission, (array) $request->input('lab', []), (array) $request->input('rad', []), $request->user());

        return back()->with('status', 'Order penunjang masuk folio dan siap dikerjakan.');
    }

    public function transfer(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        $this->nurse();
        $a = IP::transfer($admission, $request->input('room_id'), $request->input('reason'), $request->user());

        return back()->with('status', "Pasien dipindah ke kamar {$a->room_code}.");
    }

    public function discharge(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        $this->doctor();
        IP::discharge($admission, $request->all(), $request->user());

        return back()->with('status', 'Izin pulang tercatat. Tarif kamar berhenti dihitung. Arahkan keluarga ke kasir untuk settlement.');
    }

    public function checkOut(Request $request, Admission $admission)
    {
        $this->ownA($admission);
        $this->nurse();
        IP::checkOut($admission, $request->user());

        return redirect()->route('inpatient.index')->with('status', "Check-out selesai. Kamar {$admission->room_code} perlu dibersihkan.");
    }

    /** Jadwal Obat semua pasien di ruangan. */
    public function meds(Request $request)
    {
        $date = Carbon::parse($request->query('date', today()->toDateString()));
        $list = Admission::with('patient', 'medOrders.administrations')->where('outlet_id', CurrentOutlet::id())->where('status', 'admitted')->get();

        return view('inpatient::meds', ['slots' => IP::schedule($list, $date), 'date' => $date]);
    }

    public function stock()
    {
        $requests = WardStockRequest::where('outlet_id', CurrentOutlet::id())->latest()->limit(30)->get();
        $items = Entity::for('items')->newQuery()->where('is_active', true)->whereIn('category', ['obat', 'bhp', 'alkes'])->orderBy('name')->get(['id', 'name', 'unit']);
        $balances = $items->map(fn ($i) => ['item' => $i, 'qty' => StockService::balance(CurrentOutlet::id(), $i->id, IP::WARD)])->filter(fn ($r) => $r['qty'] > 0)->values();

        return view('inpatient::stock', ['requests' => $requests, 'items' => $items, 'balances' => $balances]);
    }

    public function requestRefill(Request $request)
    {
        $this->nurse();
        IP::requestRefill((string) $request->input('item_id'), $request->input('qty'), $request->user());

        return back()->with('status', 'Permintaan isi ulang dikirim ke farmasi.');
    }

    public function receiveRefill(Request $request, WardStockRequest $wardStockRequest)
    {
        $this->nurse();
        IP::receiveRefill($wardStockRequest, $request->user());

        return back()->with('status', 'Stok ruangan bertambah.');
    }

    public function sendRefill(Request $request, WardStockRequest $wardStockRequest)
    {
        IP::sendRefill($wardStockRequest, $request->user());

        return back()->with('status', 'Isi ulang dikirim ke ruangan.');
    }

    /** Farmasi: daftar permintaan isi ulang stok ruangan. */
    public function refills()
    {
        return view('inpatient::refills', ['requests' => WardStockRequest::where('outlet_id', CurrentOutlet::id())->latest()->limit(50)->get()]);
    }

    /** Kalender okupansi kamar × tanggal, plus reservasi menunggu per kelas. */
    public function calendar(Request $request)
    {
        $from = rescue(fn () => \Carbon\Carbon::parse($request->query('from', today()->toDateString())), today(), false);
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 14;

        return view('inpatient::calendar', \App\Core\Inpatient\OccupancyService::calendar($from, $days) + ['from' => $from, 'days' => $days]);
    }

    /** Laporan indikator rawat inap: BOR, ALOS, BTO, TOI. */
    public function report(Request $request)
    {
        $from = rescue(fn () => \Carbon\Carbon::parse($request->query('from', today()->startOfMonth()->toDateString())), today()->startOfMonth(), false);
        $to = rescue(fn () => \Carbon\Carbon::parse($request->query('to', today()->toDateString())), today(), false);
        if ($to->lt($from)) {
            return back()->withErrors(['to' => 'Tanggal akhir harus sesudah tanggal awal.']);
        }
        if ($from->diffInDays($to) > 366) {
            return back()->withErrors(['to' => 'Periode laporan maksimal 1 tahun.']);
        }

        return view('inpatient::report', ['r' => \App\Core\Inpatient\OccupancyService::indicators($from, $to), 'from' => $from, 'to' => $to]);
    }

    public function reservations(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $found = $q === '' ? collect() : Patient::where('outlet_id', CurrentOutlet::id())->whereNull('merged_into_id')
            ->where(fn ($w) => $w->where('mrn', $q)->orWhere('nik', $q)->orWhere('name', 'like', "%$q%"))->limit(10)->get();

        return view('inpatient::reservations', ['found' => $found, 'q' => $q, 'picked' => $request->query('patient_id') ? Patient::find($request->query('patient_id')) : null,
            'list' => RoomRequest::with('patient')->where('outlet_id', CurrentOutlet::id())->whereIn('source', ['reservasi', 'rujukan'])->latest()->limit(20)->get()]);
    }

    public function reserve(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['registration', 'outlet_admin', 'admin', 'owner'], true), 403, 'Reservasi dibuat petugas pendaftaran.');
        $patient = Patient::where('outlet_id', CurrentOutlet::id())->findOrFail($request->input('patient_id'));
        IP::request($patient, $request->input('source') === 'rujukan' ? 'rujukan' : 'reservasi', $request->all(), $request->user());

        return back()->with('status', 'Reservasi tersimpan sebagai Permintaan Kamar.');
    }

    private function nurse(): void
    {
        abort_unless(in_array(auth()->user()->role, [...IP::NURSES, 'outlet_admin', 'admin', 'owner'], true), 403, 'Aksi ini untuk perawat rawat inap.');
    }

    private function doctor(): void
    {
        abort_unless(auth()->user()->role === 'doctor', 403, 'Aksi ini untuk dokter.');
    }

    private function own(RoomRequest $r): void
    {
        abort_unless($r->outlet_id === CurrentOutlet::id(), 404);
    }

    private function ownA(Admission $a): void
    {
        abort_unless($a->outlet_id === CurrentOutlet::id(), 404);
    }
}
