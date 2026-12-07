<?php

namespace App\Modules\Emergency\Http;

use App\Core\Emergency\ErService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\ErCase;
use App\Models\Invoice;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class EmergencyController extends Controller
{
    private const REGISTRARS = ['nurse', 'registration', 'outlet_admin', 'admin', 'owner'];

    /** Papan IGD (5.2). */
    public function index()
    {
        $base = ErCase::with('patient', 'visit', 'doctor')->where('outlet_id', CurrentOutlet::id());
        $active = (clone $base)->whereIn('status', ErCase::ACTIVE)->get()->sortBy(fn (ErCase $c) => $c->sortKey())->values();
        $disposed = (clone $base)->whereIn('status', ['pulang', 'ranap', 'dirujuk', 'meninggal', 'aps'])->latest('disposed_at')->get();

        return view('emergency::index', ['active' => $active, 'disposed' => $disposed, 'duty' => ErService::dutyDoctors()]);
    }

    public function create(Request $request)
    {
        $this->allow(self::REGISTRARS);
        $found = collect();
        if ($q = trim((string) $request->query('q'))) {
            $resolved = ErService::resolveMrn($q);
            $found = $resolved ? collect([$resolved]) : Patient::where('outlet_id', CurrentOutlet::id())->whereNull('merged_into_id')
                ->where(fn ($w) => $w->where('nik', $q)->orWhere('name', 'like', "%$q%"))->limit(10)->get();
        }

        return view('emergency::create', ['found' => $found, 'q' => $q, 'payers' => config('erp.payers')]);
    }

    /** G1 Daftarkan ke IGD. */
    public function store(Request $request)
    {
        $this->allow(self::REGISTRARS);
        $case = ErService::register($request->all(), $request->user());

        return redirect()->route('igd.show', $case)->with('status', "Pasien terdaftar di IGD dengan tiket {$case->ticket}. Status: Menunggu triase.");
    }

    public function show(ErCase $case)
    {
        $this->own($case);
        $case->load('patient', 'visit.consultation', 'doctor', 'observations.recorder');
        $invoice = Invoice::where('visit_id', $case->visit_id)->first();

        return view('emergency::show', ['case' => $case, 'invoice' => $invoice,
            'roomRequest' => \App\Models\RoomRequest::where('visit_id', $case->visit_id)->latest()->first()]);
    }

    /** G2 Simpan Triase. */
    public function triage(Request $request, ErCase $case)
    {
        $this->own($case);
        $this->allow(['nurse', 'admin', 'owner']);
        ErService::triage($case, $request->all(), $request->user());

        return redirect()->route('igd.index')->with('status', "Triase {$case->ticket} tersimpan: ".ErCase::CATEGORY[$request->input('category')].'.');
    }

    /** G3 Ubah Kategori. */
    public function category(Request $request, ErCase $case)
    {
        $this->own($case);
        $this->allow(['nurse', 'admin', 'owner']);
        ErService::changeCategory($case, $request->input('category'), $request->input('reason'), $request->user());

        return back()->with('status', 'Kategori diubah.');
    }

    /** G4 Tangani: membuka halaman Pemeriksaan (akses tercatat di sana, C37). */
    public function handle(Request $request, ErCase $case)
    {
        $this->own($case);
        $this->allow(['doctor']);
        ErService::handle($case, $request->user());

        return redirect()->route('emr.show', $case->visit_id);
    }

    /** G6 Mulai Observasi. */
    public function startObservation(ErCase $case)
    {
        $this->own($case);
        $this->allow(['nurse', 'doctor', 'admin', 'owner']);
        ErService::startObservation($case);

        return back()->with('status', 'Observasi dimulai.');
    }

    /** G7 Simpan Catatan. */
    public function observe(Request $request, ErCase $case)
    {
        $this->own($case);
        $this->allow(['nurse', 'doctor', 'admin', 'owner']);
        ErService::observe($case, $request->all(), $request->user());

        return back()->with('status', 'Catatan observasi tersimpan.');
    }

    /** Disposisi ulang setelah permintaan kamar ditolak / dari Observasi (dokter jaga). */
    public function redispose(Request $request, ErCase $case)
    {
        $this->own($case);
        $this->allow(['doctor']);
        ErService::redispose($case, $request->all());

        return back()->with('status', 'Disposisi diperbarui.');
    }

    /** Surat rujukan, surat keterangan kematian, form APS. */
    public function print(ErCase $case, string $doc)
    {
        $this->own($case);
        $map = ['rujukan' => 'dirujuk', 'kematian' => 'meninggal', 'aps' => 'aps'];
        abort_unless(isset($map[$doc]) && $case->disposition === $map[$doc], 404);

        return view('emergency::print', ['case' => $case->load('patient', 'visit.consultation', 'doctor'), 'doc' => $doc, 'outlet' => CurrentOutlet::get()]);
    }

    // ---- Pasien sementara (bagian 9) ----

    public function mergeForm(Request $request, Patient $patient)
    {
        $this->allow(['registration', 'outlet_admin', 'admin', 'owner']);
        abort_unless($patient->outlet_id === CurrentOutlet::id() && $patient->is_temporary && ! $patient->merged_into_id, 404);
        $q = trim((string) $request->query('q'));
        $found = $q === '' ? collect() : Patient::where('outlet_id', CurrentOutlet::id())->where('is_temporary', false)->whereNull('merged_into_id')
            ->where(fn ($w) => $w->where('mrn', $q)->orWhere('nik', $q)->orWhere('name', 'like', "%$q%"))->limit(10)->get();

        return view('emergency::merge', ['temp' => $patient, 'found' => $found, 'q' => $q]);
    }

    /** G12 Gabungkan. */
    public function merge(Request $request, Patient $patient)
    {
        $this->allow(['registration', 'outlet_admin', 'admin', 'owner']);
        $target = Patient::where('outlet_id', CurrentOutlet::id())->findOrFail($request->input('target_id'));
        ErService::merge($patient, $target, $request->user());

        return redirect()->route('patients.show', $target)->with('status', "Pasien sementara {$patient->mrn} digabungkan ke {$target->name} ({$target->mrn}).");
    }

    public function complete(Request $request, Patient $patient)
    {
        $this->allow(['registration', 'outlet_admin', 'admin', 'owner']);
        $d = $request->validate(['name' => 'required|string|max:120', 'birth_date' => 'required|date|before_or_equal:today', 'sex' => 'required|in:L,P',
            'nik' => 'nullable|digits:16|unique:patients,nik', 'phone' => 'nullable|string|max:20'],
            ['name.required' => 'Isi nama pasien.', 'birth_date.required' => 'Isi tanggal lahir.', 'nik.digits' => 'NIK harus 16 digit.']);
        ErService::complete($patient, $d, $request->user());

        return redirect()->route('patients.show', $patient)->with('status', "Data pasien dilengkapi. No. RM baru {$patient->fresh()->mrn}.");
    }

    private function allow(array $roles): void
    {
        abort_unless(in_array(auth()->user()->role, $roles, true), 403, 'Aksi ini tidak tersedia untuk peran Anda.');
    }

    private function own(ErCase $case): void
    {
        abort_unless($case->outlet_id === CurrentOutlet::id(), 404);
    }
}
