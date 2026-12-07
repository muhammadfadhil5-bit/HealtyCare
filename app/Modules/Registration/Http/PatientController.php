<?php

namespace App\Modules\Registration\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Core\Support\PageSize;
use App\Models\Patient;
use App\Models\PatientPayer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class PatientController extends Controller
{
    private function rules(?Patient $p = null): array
    {
        return [
            'name' => 'required|string|max:150',
            'nik' => ['nullable', 'digits:16', Rule::unique('patients', 'nik')->ignore($p?->id)],
            'birth_date' => 'required|date|before_or_equal:today',
            'sex' => 'required|in:L,P',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'allergies' => 'nullable|string|max:500',
            'ihs_number' => 'nullable|string|max:40',
        ];
    }

    public function index(Request $request)
    {
        if ($request->hasAny(['date', 'month', 'year', 'poli', 'status'])) return redirect()->route('queue.index', $request->query());
        $q = Patient::query()->orderBy('name');
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('mrn', 'like', "%$s%")->orWhere('nik', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")
                ->orWhere('temp_mrn', 'like', "%$s%"))->whereNull('merged_into_id'); // No. RM sementara IGD → pasien asli
        }

        return view('registration::patients.index', ['patients' => $q->paginate(PageSize::from($request))->withQueryString(), 'q' => $s ?? '']);
    }

    public function create(Request $request)
    {
        $patient = new Patient;
        $remote = null;
        if ($nik = $request->query('nik')) {
            $remote = $this->cloudLookup((string) $nik);
            if ($remote['found'] ?? false) {
                $patient->fill(array_intersect_key($remote['patient'], array_flip(['name', 'nik', 'birth_date', 'sex', 'phone', 'address', 'allergies', 'ihs_number'])));
            }
        }

        return view('registration::patients.form', ['patient' => $patient, 'remote' => $remote]);
    }

    /** Cari data induk pasien di cloud (cabang lain). Gagal jaringan = diabaikan, pendaftaran tetap bisa manual. */
    private function cloudLookup(string $nik): ?array
    {
        $outlet = CurrentOutlet::get();
        $cloud = rtrim((string) config('erp.cloud_url'), '/');
        if (! $cloud || ! $outlet?->sync_key || ! preg_match('/^\d{16}$/', $nik)) {
            return null;
        }
        try {
            $res = \Illuminate\Support\Facades\Http::withHeaders(['X-Outlet-Key' => $outlet->sync_key])->acceptJson()->timeout(5)->get("$cloud/api/patients/lookup", ['nik' => $nik]);

            return $res->successful() ? $res->json() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $outlet = CurrentOutlet::get();
        $data['outlet_id'] = $outlet->id;
        $data['mrn'] = $outlet->code.'-'.str_pad((string) CurrentOutlet::next('mrn:'.$outlet->id), 6, '0', STR_PAD_LEFT);
        $patient = Patient::create($data);

        return redirect()->route('patients.show', $patient)->with('status', "Pasien terdaftar: {$patient->mrn}");
    }

    public function show(Patient $patient)
    {
        $patient->load('payers', 'visits.doctor');

        return view('registration::patients.show', [
            'patient' => $patient,
            'polis' => CurrentOutlet::polis(),
            'doctors' => \App\Models\User::where('role', 'doctor')->orderBy('name')->get(),
            'payers' => config('erp.payers'),
        ]);
    }

    public function edit(Patient $patient)
    {
        return view('registration::patients.form', ['patient' => $patient]);
    }

    public function update(Request $request, Patient $patient)
    {
        $patient->update($request->validate($this->rules($patient)) + ['share_history' => $request->boolean('share_history')]);

        return redirect()->route('patients.show', $patient)->with('status', 'Data pasien diperbarui.');
    }

    /** Pasien tidak dihapus, hanya dinonaktifkan. */
    public function toggle(Patient $patient)
    {
        $patient->update(['is_active' => ! $patient->is_active]);

        return back()->with('status', $patient->is_active ? 'Pasien diaktifkan.' : 'Pasien dinonaktifkan.');
    }

    public function addPayer(Request $request, Patient $patient)
    {
        $data = $request->validate([
            'type' => 'required|in:bpjs,asuransi,perusahaan',
            'provider_name' => 'nullable|string|max:150',
            'policy_no' => 'required|string|max:60',
            'priority' => 'nullable|integer|min:1|max:9',
        ]);
        $data['priority'] = $data['priority'] ?? ($patient->payers()->count() + 1);
        $patient->payers()->create($data);

        return back()->with('status', 'Penjamin ditambahkan.');
    }

    public function togglePayer(PatientPayer $payer)
    {
        $payer->update(['is_active' => ! $payer->is_active]);

        return back();
    }
}
