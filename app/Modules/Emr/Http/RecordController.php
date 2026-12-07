<?php

namespace App\Modules\Emr\Http;

use App\Core\Emr\MedicalHistory;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Outlet\ModuleResolver;
use App\Models\Patient;
use App\Models\PatientDocument;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Menu Rekam Medis: membaca RME yang sudah terkunci (Spec Rekam Medis 6.1–6.3, 7, 10, 11). */
class RecordController extends Controller
{
    public const PURPOSES = ['permintaan_pasien' => 'Permintaan pasien', 'asuransi' => 'Asuransi', 'rujukan' => 'Rujukan', 'lainnya' => 'Lainnya'];

    /** Hanya dokter yang membaca riwayat; role lain 403 dan tercatat (bagian 3 dan 10). */
    private function doctorOnly(?Patient $p = null, ?Visit $v = null): void
    {
        if (auth()->user()?->role !== 'doctor') {
            MedicalHistory::log('emr_access_denied', $p, $v, ['reason' => 'role']);
            abort(403, 'Riwayat rekam medis hanya bisa dibuka dokter.');
        }
    }

    public function index(Request $request)
    {
        $this->doctorOnly();
        $s = array_map(fn ($x) => trim((string) $x), $request->only(['mrn', 'nik', 'bpjs', 'name', 'dob']));
        $searched = collect($s)->filter()->isNotEmpty();
        $patients = collect();
        $message = null;
        if ($searched) {
            [$patients, $message] = $this->search($s);
        }
        $readings = app(ModuleResolver::class)->isEnabled('Radiology') ? ReadingController::pending(auth()->id()) : collect();

        return view('emr::records.index', compact('s', 'searched', 'patients', 'message', 'readings'));
    }

    private function search(array $s): array
    {
        $q = Patient::where('outlet_id', CurrentOutlet::id());
        if (($s['nik'] ?? '') !== '' && ! preg_match('/^\d{16}$/', $s['nik'])) {
            return [collect(), 'NIK harus 16 digit.'];
        }
        if (($s['mrn'] ?? '') !== '') {
            // Spec IGD 9: No. RM sementara yang sudah digabung menunjuk ke pasien asli.
            $hit = \App\Core\Emergency\ErService::resolveMrn($s['mrn']);
            $q->whereKey($hit?->id ?? '-');
        } elseif (($s['nik'] ?? '') !== '') {
            $q->where('nik', $s['nik']);
        } elseif (($s['bpjs'] ?? '') !== '') {
            $q->whereHas('payers', fn ($p) => $p->where('type', 'bpjs')->where('policy_no', $s['bpjs']));
        } elseif (($s['name'] ?? '') !== '' && ($s['dob'] ?? '') === '') {
            return [collect(), 'Isi tanggal lahir juga, atau cari pakai No. RM, NIK, atau No. BPJS.'];
        } else {
            $q->where('name', 'like', '%'.($s['name'] ?? '').'%')->whereDate('birth_date', $s['dob']);
        }
        $rows = $q->limit(21)->get();
        if ($rows->isEmpty()) {
            return [collect(), 'Pasien tidak ditemukan. Periksa kembali nomor atau tanggal lahir.'];
        }
        if ($rows->count() > 20) {
            return [$rows->take(20), 'Terlalu banyak hasil. Tambahkan tanggal lahir atau pakai No. RM.'];
        }

        return [$rows, null];
    }

    public function patient(Patient $patient)
    {
        abort_unless($patient->outlet_id === CurrentOutlet::id(), 404);
        $this->doctorOnly($patient);
        MedicalHistory::log('emr_history_opened', $patient);
        $visits = MedicalHistory::query($patient)->paginate(20);
        $entries = $visits->getCollection()->map(fn ($v) => MedicalHistory::entry($v));

        return view('emr::records.patient', ['p' => $patient, 'visits' => $visits, 'entries' => $entries, 'summary' => MedicalHistory::summary($patient),
            'documents' => PatientDocument::where('patient_id', $patient->id)->orderByDesc('created_at')->get()]);
    }

    public function visit(Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        $this->doctorOnly($visit->patient, $visit);
        abort_unless(MedicalHistory::locked($visit), 403, 'Kunjungan ini sedang diperiksa. Isinya bisa dibaca setelah RME terkunci.');
        MedicalHistory::log('emr_visit_opened', $visit->patient, $visit);

        return view('emr::records.visit', ['e' => MedicalHistory::entry($visit), 'p' => $visit->patient, 'canAddendum' => ConsultationController::canAddendum($visit), 'purposes' => self::PURPOSES]);
    }

    /** RM7: riwayat cabang lain hanya bila pasien setuju (C38). Sumber cloud belum tersedia (PT-1). */
    public function crossBranch(Patient $patient)
    {
        abort_unless($patient->outlet_id === CurrentOutlet::id(), 404);
        $this->doctorOnly($patient);
        if (! $patient->share_history) {
            MedicalHistory::log('emr_access_denied', $patient, null, ['reason' => 'no_consent']);
            abort(403, 'Pasien belum mengizinkan riwayat cabang lain ditampilkan.');
        }
        MedicalHistory::log('emr_cross_branch_opened', $patient);

        return back()->with('cross_branch', 'Riwayat cabang lain tidak bisa dimuat saat offline.');
    }

    /** RM9 / RM10: cetak resume per kunjungan, dokter atau pendaftaran (keperluan wajib). */
    public function resume(Request $request, Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        $role = auth()->user()?->role;
        if (! in_array($role, ['doctor', 'registration'], true)) {
            MedicalHistory::log('emr_access_denied', $visit->patient, $visit, ['reason' => 'role']);
            abort(403);
        }
        abort_unless(MedicalHistory::locked($visit), 409, 'RME kunjungan ini belum terkunci.');
        $purpose = (string) $request->input('purpose');
        if ($role === 'registration' || $request->has('purpose')) {
            if (! isset(self::PURPOSES[$purpose])) {
                throw ValidationException::withMessages(['purpose' => 'Pilih keperluan cetak resume.']);
            }
            if ($purpose === 'lainnya' && trim((string) $request->input('purpose_note')) === '') {
                throw ValidationException::withMessages(['purpose_note' => 'Isi keperluan lainnya.']);
            }
        }
        $label = $purpose === 'lainnya' ? 'Lainnya: '.trim((string) $request->input('purpose_note')) : (self::PURPOSES[$purpose] ?? 'Dokter');
        MedicalHistory::log('emr_resume_printed', $visit->patient, $visit, ['purpose' => $label]);

        return view('emr::records.resume', ['e' => MedicalHistory::entry($visit), 'p' => $visit->patient, 'purpose' => $label, 'outlet' => CurrentOutlet::get()]);
    }

    /** RM12: unggah dokumen pasien (dokter atau pendaftaran). */
    public function upload(Request $request, Patient $patient)
    {
        abort_unless($patient->outlet_id === CurrentOutlet::id(), 404);
        abort_unless(in_array(auth()->user()?->role, ['doctor', 'registration'], true), 403);
        $d = $request->validate(['category' => 'required|in:'.implode(',', array_keys(PatientDocument::CATEGORIES)), 'file' => 'required|file|mimes:jpg,jpeg,png,pdf|max:10240'],
            ['category.required' => 'Pilih kategori dokumen.', 'file.required' => 'Pilih file yang diunggah.']);
        $path = $request->file('file')->store('patient-documents/'.$patient->id, 'local');
        PatientDocument::create(['outlet_id' => CurrentOutlet::id(), 'patient_id' => $patient->id, 'category' => $d['category'], 'name' => $request->file('file')->getClientOriginalName(),
            'path' => $path, 'uploaded_by' => auth()->id(), 'uploaded_by_name' => auth()->user()->name]);

        return back()->with('status', 'Dokumen tersimpan.');
    }

    public function document(PatientDocument $document)
    {
        abort_unless($document->outlet_id === CurrentOutlet::id(), 404);
        $this->doctorOnly(Patient::find($document->patient_id));

        return Storage::disk('local')->response($document->path, $document->name);
    }
}
