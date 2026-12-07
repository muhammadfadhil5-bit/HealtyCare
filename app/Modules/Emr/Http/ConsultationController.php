<?php

namespace App\Modules\Emr\Http;

use App\Core\Billing\BillingService;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Outlet\ModuleResolver;
use App\Models\Consultation;
use App\Models\Entity;
use App\Models\Tariff;
use App\Models\Visit;
use App\Modules\Emr\Services\EncounterPublisher;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ConsultationController extends Controller
{
    /** Antrian Saya: hanya memanggil pasien (Panggil, Panggil Ulang, Lewati). Tidak membuka data medis (Spec Rekam Medis 2). */
    public function index(Request $request)
    {
        $user = $request->user();
        $visits = $this->today($user)->where(fn ($w) => $w->where('status', 'registered')
            ->orWhere(fn ($x) => $x->where('status', 'in_exam')->whereHas('consultation', fn ($c) => $c->where('status', '!=', 'final'))))->get()
            ->sortBy(fn ($v) => [$v->queueEntries->last()?->position ?? PHP_INT_MAX, $v->queue_no])->values();

        return view('emr::index', ['visits' => $visits, 'polis' => CurrentOutlet::polis()]);
    }

    /** Pemeriksaan: pasien hari ini yang sudah dipanggil dan RME-nya masih Draf; tombol Lanjutkan. */
    public function exams(Request $request)
    {
        $visits = $this->today($request->user())->where('status', 'in_exam')
            ->whereHas('consultation', fn ($c) => $c->where('status', '!=', 'final'))->orderBy('queue_no')->get();

        return view('emr::exams', ['visits' => $visits, 'polis' => CurrentOutlet::polis()]);
    }

    private function today($user)
    {
        return Visit::with(['patient', 'queueEntries' => fn ($q) => $q->where('stage', 'doctor')])
            ->where('outlet_id', CurrentOutlet::id())->whereDate('visit_date', today())->where('poli', '!=', 'igd') // pasien IGD lewat Papan IGD
            ->when($user->role === 'doctor', fn ($q) => $q->where(fn ($w) => $w->where('doctor_id', $user->id)->orWhereNull('doctor_id')));
    }

    public function show(Visit $visit)
    {
        $this->guard($visit);
        abort_if($visit->status === 'cancelled', 409, 'Kunjungan dibatalkan.');
        // Spec 5.2: pasien harus selesai triase sebelum diperiksa dokter.
        abort_if(in_array($visit->status, ['triage_waiting', 'in_triage'], true), 409, 'Pasien '.$visit->queue_code.' masih di tahap triase.');

        if ($visit->poli === 'igd' && ($erCase = \App\Models\ErCase::where('visit_id', $visit->id)->first())) {
            if (auth()->user()->role === 'doctor') {
                abort_unless(app(\App\Core\Outlet\DoctorMenuPolicy::class)->allows(auth()->user(), 'Emergency'), 403, 'Anda tidak terjadwal sebagai dokter jaga IGD hari ini.');
                if (in_array($erCase->status, \App\Models\ErCase::ACTIVE, true)) {
                    \App\Core\Emergency\ErService::handle($erCase, auth()->user()); // G4 Tangani
                }
                $visit->refresh();
            } else {
                abort_unless($visit->consultation, 409, 'Pasien IGD ini belum ditangani dokter jaga.');
            }
        }

        // Membuka kunjungan = mulai periksa
        $c = $visit->consultation;
        if (! $c) {
            $c = DB::transaction(function () use ($visit) {
                $visit->update(['status' => 'in_exam', 'doctor_id' => $visit->doctor_id ?? (auth()->user()->role === 'doctor' ? auth()->id() : null)]);

                // Tindakan konsultasi poli langsung tercatat (pelaksana = dokter login); dokter tinggal menambah tindakan lain.
                $kons = Tariff::where('code', 'KONS-'.strtoupper($visit->poli))->where('is_active', true)->first();

                return Consultation::create(['visit_id' => $visit->id, 'doctor_id' => $visit->doctor_id ?? auth()->id(), 'status' => 'draft',
                    'procedures' => $kons ? [self::performed(['tariff_id' => $kons->id, 'qty' => 1])] : []]);
            });
        }

        self::auditAccess($visit, 'emr_opened');
        $visit->load('patient.payers');
        $mods = app(ModuleResolver::class);
        $labTests = $mods->isEnabled('Laboratory') ? Entity::for('lab_tests')->newQuery()->where('is_active', true)->orderBy('name')->get() : collect();
        $radExams = $mods->isEnabled('Radiology') ? Entity::for('rad_exams')->newQuery()->where('is_active', true)->orderBy('name')->get() : collect();
        // Hasil penunjang kunjungan ini: hasil lab baru tampil setelah Divalidasi; radiologi setelah bacaan disimpan.
        $results = self::supportResults([$visit->id], $mods)->get($visit->id, collect());

        // Riwayat: hasil lab/radiologi kunjungan sebelumnya ikut tampil (D09: pasien daftar ulang membawa hasil).
        // Spec Rekam Medis 6.4: 3 kunjungan terakhir sebelum hari ini yang RME-nya sudah terkunci.
        $history = \App\Core\Emr\MedicalHistory::query($visit->patient, $visit->id)->whereDate('visit_date', '<', $visit->visit_date)->get()
            ->filter(fn ($h) => \App\Core\Emr\MedicalHistory::locked($h))->take(3)->map(fn ($h) => \App\Core\Emr\MedicalHistory::entry($h))->values();
        $historyResults = collect();

        // Spec IGD 5.4: pasien IGD memakai halaman ini dengan bagian Disposisi; hanya dokter jaga yang mengisi (IG13).
        $er = $visit->poli === 'igd' ? \App\Models\ErCase::where('visit_id', $visit->id)->first() : null;

        return view('emr::show', [
            'er' => $er, 'roomClasses' => $er ? (config('entities.rooms.fields.class.o') ?? []) : [],
            'historyResults' => $historyResults,
            'labTests' => $labTests, 'radExams' => $radExams, 'results' => $results,
            'visit' => $visit,
            'c' => $c,
            'locked' => $c->status === 'final' || ($er && auth()->user()->role !== 'doctor'),
            'tariffs' => Tariff::where('is_active', true)->whereIn('category', ['konsultasi', 'tindakan'])->orderBy('category')->orderBy('name')->get(),
            'drugs' => Entity::for('items')->newQuery()->where('category', 'obat')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit']),
            'canAddendum' => self::addendumBlocker($visit, $c) === null,
            'history' => $history,
            // Spec Rujukan 5.1 & 5.4
            'facilities' => Entity::for('facilities')->newQuery()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'refDefaults' => \App\Core\Emr\ReferralService::defaults($visit, $c, $results),
            'referralRow' => \App\Models\Referral::where('visit_id', $visit->id)->first(),
        ]);
    }

    public function save(Request $request, Visit $visit)
    {
        $c = $this->editable($visit);
        $c->update($this->payload($request, $visit));
        if ($request->expectsJson()) {
            return response()->json(['saved_at' => now()->format('H.i')]);
        }

        return back()->with('status', 'Draf tersimpan.');
    }

    public function finalize(Request $request, Visit $visit)
    {
        $c = $this->editable($visit);
        $c->fill($this->payload($request, $visit));

        // Spec Halaman Dokter bagian 7: semua aturan dicek, semua pesan tampil bersamaan.
        $missing = [];
        $dx = collect($c->diagnoses)->where('icd10', '!=', null);
        if ($dx->isEmpty()) {
            $missing['diagnoses'] = 'Tambahkan minimal satu diagnosa ICD-10 sebelum menyelesaikan pemeriksaan.';
        } elseif ($dx->where('primary', true)->count() > 1) {
            $missing['diagnoses'] = 'Pilih satu diagnosa utama.';
        }
        if (blank($c->assessment)) {
            $missing['assessment'] = 'Isi bagian Asesmen sebelum menyelesaikan pemeriksaan.';
        }
        if (blank($c->plan)) {
            $missing['plan'] = 'Isi bagian Plan sebelum menyelesaikan pemeriksaan.';
        }
        if (empty($c->procedures)) {
            $missing['procedures'] = 'Tambahkan minimal satu tindakan, misalnya konsultasi, sebelum menyelesaikan pemeriksaan.';
        }
        // Spec IGD G9: Tetapkan Disposisi menggantikan Selesai Periksa; isian disposisi ikut wajib.
        $er = $visit->poli === 'igd' ? \App\Models\ErCase::where('visit_id', $visit->id)->first() : null;
        $dispo = null;
        $dispoData = [];
        if ($er) {
            [$dispo, $dispoData, $dispoErrors] = \App\Core\Emergency\ErService::validateDisposition($request->all());
            $missing += $dispoErrors;
        }
        // Spec Rawat Inap 20: dokter poli memutuskan rawat inap saat Selesai Periksa → Permintaan Kamar.
        $admit = ! $er && $request->boolean('admit');
        if ($admit) {
            if (trim((string) $request->input('admit_reason')) === '') $missing['admit_reason'] = 'Isi alasan rawat / diagnosa awal.';
            if (! isset(\App\Core\Inpatient\InpatientService::classes()[$request->input('admit_class')])) $missing['admit_class'] = 'Pilih kelas kamar yang diminta.';
        }
        if (! $er) {
            $missing += \App\Core\Emr\ReferralService::errors($c->referral); // Spec Rujukan bagian 8
        }
        if ($missing) {
            $c->save();

            return back()->withErrors($missing);
        }

        DB::transaction(function () use ($c, $visit, $er, $dispo, $dispoData, $admit, $request) {
            $c->fill(['status' => 'final', 'finalized_at' => now()])->save();
            $visit->update(['status' => 'done', 'destination' => self::destination($visit, $c)]);
            $invoice = BillingService::createForVisit($visit, $c->fresh());
            \App\Core\Lab\SupportOrders::place($visit->fresh(), $c->fresh(), $invoice);
            \App\Core\Pharmacy\PharmacyService::fromConsultation($visit->fresh(), $c->fresh(), $invoice); // Spec Farmasi F1
            EncounterPublisher::publish($visit, $c->fresh());
            if (! $er) {
                \App\Core\Emr\ReferralService::createOnFinalize($visit, $c->fresh(), $invoice);
            }
            if ($admit) {
                $visit->update(['destination' => 'ranap']);
                \App\Core\Inpatient\InpatientService::request($visit->patient, 'poli', ['reason' => $request->input('admit_reason'), 'room_class' => $request->input('admit_class')], auth()->user(), $visit->fresh());
            }
            if ($er) {
                \App\Core\Emergency\ErService::dispose($er, $dispo, $dispoData);
                \App\Core\Emergency\ErService::closeIfSettled($invoice->fresh());
            }
        });
        if ($er) {
            return redirect()->route('igd.show', $er)->with('status', 'Disposisi '.\App\Models\ErCase::DISPOSITION[$dispo].' ditetapkan. Rekam medis terkunci.');
        }

        $to = Visit::DESTINATION[$visit->fresh()->destination] ?? 'Kasir & farmasi';

        return redirect()->route('emr.index')->with('status', "Pemeriksaan {$visit->queue_code} selesai. Rekam medis terkunci. Pasien diarahkan ke: {$to}.");
    }

    /** Tujuan otomatis dari isian (bagian 9): order penunjang + penjamin Umum → bayar dulu di kasir. */
    public static function destination(Visit $visit, Consultation $c): string
    {
        $hasOrders = ! empty($c->orders['lab'] ?? []) || ! empty($c->orders['rad'] ?? []);
        if (! $hasOrders) {
            return 'cashier_pharmacy';
        }

        return \App\Core\Lab\SupportOrders::needsPaymentFirst($visit, $c->orders ?? []) ? 'cashier_lab' : 'lab';
    }

    /** Addendum RME terkunci: dokter yang sama, hari pemeriksaan, sebelum jam tutup outlet (C46). */
    public function addendum(Request $request, Visit $visit)
    {
        $this->guard($visit);
        $c = $visit->consultation ?? abort(404);
        abort_unless($c->status === 'final', 409, 'Rekam medis masih draf; ubah langsung isiannya.');
        if ($why = self::addendumBlocker($visit, $c)) {
            return back()->withErrors(['addendum' => $why]);
        }
        $text = trim((string) $request->input('text'));
        // Spec Rujukan RJ7: addendum koreksi rujukan → versi baru bertanda Revisi.
        $fix = array_filter((array) $request->input('referral_fix', []), fn ($v) => trim((string) $v) !== '');
        if ($fix && ($ref = \App\Models\Referral::where('visit_id', $visit->id)->where('kind', 'keluar')->first())) {
            \App\Core\Emr\ReferralService::revise($ref, $fix, auth()->user());
            $text = trim($text.' [Koreksi rujukan revisi ke-'.$ref->revision.']');
        }
        if ($text === '') {
            return back()->withErrors(['addendum' => 'Isi catatan tambahan sebelum menyimpan.'])->withInput();
        }
        $c->update(['addenda' => array_merge($c->addenda ?? [], [['at' => now()->toIso8601String(), 'by' => auth()->id(), 'by_name' => auth()->user()->name, 'text' => mb_substr($text, 0, 3000)]])]);

        return back()->with('status', 'Catatan tambahan tersimpan.');
    }

    public static function canAddendum(Visit $visit): bool
    {
        return $visit->consultation && self::addendumBlocker($visit, $visit->consultation) === null;
    }

    private static function addendumBlocker(Visit $visit, Consultation $c): ?string
    {
        if ($c->status !== 'final') {
            return 'draft';
        }
        if ((int) $c->doctor_id !== (int) auth()->id()) {
            return 'Catatan tambahan hanya bisa dibuat oleh dokter pemeriksa.';
        }
        $close = CurrentOutlet::get()?->closes_at ?? null;
        $deadline = $c->finalized_at->copy()->endOfDay();
        if ($close) {
            $deadline = $c->finalized_at->copy()->setTimeFromTimeString($close);
        }
        if (! $c->finalized_at->isToday() || now()->greaterThan($deadline)) {
            return 'Catatan tambahan hanya bisa dibuat sampai jam tutup outlet pada hari pemeriksaan.';
        }

        return null;
    }

    public function printRx(Visit $visit)
    {
        $this->guard($visit);
        $c = Consultation::where('visit_id', $visit->id)->firstOrFail();
        abort_unless($c->status === 'final', 409, 'Cetak setelah pemeriksaan difinalisasi.');

        return view('emr::print-rx', ['visit' => $visit->load('patient', 'doctor'), 'c' => $c, 'outlet' => \App\Core\Outlet\CurrentOutlet::get()]);
    }

    public function printSick(Request $request, Visit $visit)
    {
        $this->guard($visit);
        $c = Consultation::where('visit_id', $visit->id)->firstOrFail();
        $days = max(1, min(30, (int) $request->query('hari', 1)));

        return view('emr::print-sick', ['visit' => $visit->load('patient', 'doctor'), 'c' => $c, 'days' => $days, 'outlet' => \App\Core\Outlet\CurrentOutlet::get()]);
    }

    private function editable(Visit $visit): Consultation
    {
        $this->guard($visit);
        $c = $visit->consultation ?? abort(404);
        abort_if($c->status === 'final', 409, 'Rekam medis sudah terkunci. Gunakan Tambah Catatan untuk koreksi.');
        // Spec IGD 2: SOAP, diagnosa, tindakan, resep, dan disposisi IGD hanya diisi dokter jaga.
        abort_if($visit->poli === 'igd' && auth()->user()->role !== 'doctor', 403, 'Rekam medis IGD hanya diisi dokter jaga.');

        return $c;
    }

    /** Baris kosong dibuang dari isian form. */
    private function payload(Request $request, ?Visit $visit = null): array
    {
        $d = $request->validate([
            'subjective' => 'nullable|string|max:3000', 'objective' => 'nullable|string|max:3000',
            'assessment' => 'nullable|string|max:3000', 'plan' => 'nullable|string|max:3000', 'referral' => 'nullable|array', 'referral.*' => 'nullable|string|max:3000',
            'vitals' => 'nullable|array', 'vitals.*' => 'nullable|string|max:20',
            'diagnoses' => 'nullable|array', 'diagnoses.*.icd10' => 'nullable|string|max:10', 'diagnoses.*.name' => 'nullable|string|max:200',
            'dx_primary' => 'nullable|string|max:220', 'dx_extra' => 'nullable|array', 'dx_extra.*' => 'nullable|string|max:220',
            'procedures' => 'nullable|array', 'procedures.*.tariff_id' => 'nullable|exists:tariffs,id', 'procedures.*.qty' => 'nullable|integer|min:1|max:99',
            'orders' => 'nullable|array', 'orders.lab' => 'nullable|array', 'orders.lab.*' => 'nullable|string', 'orders.rad' => 'nullable|array', 'orders.rad.*' => 'nullable|string',
            'prescriptions' => 'nullable|array', 'prescriptions.*.drug_name' => 'nullable|string|max:150', 'prescriptions.*.dosage' => 'nullable|string|max:100',
            'prescriptions.*.qty' => 'nullable|integer|min:0|max:999', 'prescriptions.*.instruction' => 'nullable|string|max:100',
            'prescriptions.*.item_id' => 'nullable|string|max:64', 'prescriptions.*.unit' => 'nullable|string|max:30',
            // Spec Farmasi Klinik 10: racikan (komponen + jumlah per racikan).
            'compounds' => 'nullable|array', 'compounds.*.name' => 'nullable|string|max:100', 'compounds.*.form' => 'nullable|string|max:30', 'compounds.*.count' => 'nullable|integer|min:0|max:999',
            'compounds.*.instruction' => 'nullable|string|max:100', 'compounds.*.components' => 'nullable|array', 'compounds.*.components.*.item_id' => 'nullable|string|max:64',
            'compounds.*.components.*.qty' => 'nullable|numeric|min:0|max:999',
        ]);

        $d['vitals'] = array_filter($d['vitals'] ?? [], fn ($v) => $v !== null && $v !== '');
        // Form baru: "Diagnosis utama" + "Diagnosis tambahan" berisi "KODE · Nama" dari daftar ICD-10.
        if ($request->exists('dx_primary')) {
            $d['diagnoses'] = [];
            foreach (array_merge([$d['dx_primary'] ?? null], $d['dx_extra'] ?? []) as $i => $text) {
                if (blank($text)) {
                    continue;
                }
                $parsed = self::parseDiagnosis($text);
                if (! $parsed) {
                    throw \Illuminate\Validation\ValidationException::withMessages([$i === 0 ? 'dx_primary' : 'dx_extra' => "\"$text\" bukan kode ICD-10. Pilih dari daftar, mis. J06.9 · ISPA."]);
                }
                $d['diagnoses'][] = $parsed + ['primary' => $i === 0 && ! blank($d['dx_primary'] ?? null)];
            }
            $d['diagnoses'] = array_values(collect($d['diagnoses'])->unique('icd10')->all());
        }
        unset($d['dx_primary'], $d['dx_extra']);
        $d['diagnoses'] = array_values(array_filter($d['diagnoses'] ?? [], fn ($r) => ! empty($r['icd10'])));
        // Pelaksana tindakan selalu dokter yang login; isian pelaksana dari form/API diabaikan (D06).
        $d['procedures'] = array_values(array_map(fn ($r) => self::performed($r), array_filter($d['procedures'] ?? [], fn ($r) => ! empty($r['tariff_id']))));
        if (! $request->has('procedures') && ! $request->exists('dx_primary')) {
            unset($d['procedures']); // permintaan API tanpa daftar tindakan: tindakan yang sudah tercatat tetap
        }
        $d['orders'] = ['lab' => array_values(array_unique(array_filter($d['orders']['lab'] ?? []))), 'rad' => array_values(array_unique(array_filter($d['orders']['rad'] ?? [])))];
        $d['prescriptions'] = array_values(array_filter($d['prescriptions'] ?? [], fn ($r) => ! empty($r['drug_name']) && empty($r['components'])));
        if ($request->has('compounds')) {
            $cerr = [];
            foreach ($d['compounds'] ?? [] as $ci => $cp) {
                $comps = array_values(array_filter($cp['components'] ?? [], fn ($x) => ! empty($x['item_id'])));
                if (blank($cp['name'] ?? null) && ! $comps) continue;
                $label = trim($cp['name'] ?? '') ?: 'Racikan '.($ci + 1);
                if (! $comps) $cerr["compounds.$ci.components"] = "Tambahkan komponen racikan. ($label)";
                if ((int) ($cp['count'] ?? 0) < 1) $cerr["compounds.$ci.count"] = "Isi jumlah racikan minimal 1. ($label)";
                if (blank($cp['instruction'] ?? null)) $cerr["compounds.$ci.instruction"] = "Isi aturan pakai. ($label)";
                $rows = [];
                foreach ($comps as $x) {
                    $it = Entity::for('items')->newQuery()->find($x['item_id']);
                    if (! $it || (float) ($x['qty'] ?? 0) <= 0) { $cerr["compounds.$ci.components"] = "Pilih obat dan isi jumlah per racikan. ($label)"; continue; }
                    if ($hit = self::allergyHit($visit->patient->allergies ?? '', $it->name)) $cerr["compounds.$ci.components"] = "Pasien alergi terhadap {$hit}. Obat {$it->name} tidak bisa diresepkan. Pilih obat lain.";
                    $rows[] = ['item_id' => $it->id, 'drug_name' => $it->name, 'qty' => (float) $x['qty']];
                }
                $d['prescriptions'][] = ['drug_name' => 'Racikan: '.$label, 'qty' => (int) ($cp['count'] ?? 0), 'unit' => trim($cp['form'] ?? '') ?: 'bungkus',
                    'instruction' => trim($cp['instruction'] ?? ''), 'components' => $rows];
            }
            if ($cerr) throw \Illuminate\Validation\ValidationException::withMessages($cerr);
        } elseif ($c = $visit?->consultation) {
            foreach ($c->prescriptions ?? [] as $old) if (! empty($old['components'])) $d['prescriptions'][] = $old; // simpan otomatis tanpa form racikan
        }
        unset($d['compounds']);
        // Spec 5.2 Bagian Resep: jumlah ≥ 1, aturan pakai wajib, obat tidak dobel, obat yang dialergikan ditolak.
        $blocked = [];
        $seen = [];
        foreach ($d['prescriptions'] as $i => $r) {
            if (! empty($r['components'])) continue; // racikan sudah dicek di atas
            if ((int) ($r['qty'] ?? 0) < 1) {
                $blocked["prescriptions.$i.qty"] = "Isi jumlah minimal 1. ({$r['drug_name']})";
            }
            if (blank($r['instruction'] ?? null) && blank($r['dosage'] ?? null)) {
                $blocked["prescriptions.$i.instruction"] = "Isi aturan pakai. ({$r['drug_name']})";
            }
            $key = mb_strtolower(trim($r['drug_name']));
            if (isset($seen[$key])) {
                $blocked["prescriptions.$i.drug_name"] = "Obat ini sudah ada di resep. Ubah jumlahnya di tabel. ({$r['drug_name']})";
            }
            $seen[$key] = true;
            if ($hit = self::allergyHit($visit->patient->allergies ?? '', $r['drug_name'])) {
                $blocked["prescriptions.$i.drug_name"] = "Pasien alergi terhadap {$hit}. Obat {$r['drug_name']} tidak bisa diresepkan. Pilih obat lain.";
            }
        }
        if ($blocked) {
            throw \Illuminate\Validation\ValidationException::withMessages($blocked);
        }
        if (array_key_exists('referral', $d)) {
            $d['referral'] = \App\Core\Emr\ReferralService::normalize($d['referral'] ?? null); // Spec Rujukan 5.1
        }

        return $d;
    }

    /**
     * Hasil penunjang per kunjungan: [visit_id => [['kind','name','status','text','flag','corrected','final']]].
     * Hasil lab yang belum divalidasi hanya tampil sebagai "Menunggu validasi" (Spec Lab & Radiologi LR06).
     */
    public static function supportResults(array $visitIds, ModuleResolver $mods, bool $finalOnly = false)
    {
        $rows = collect();
        if ($mods->isEnabled('Laboratory')) {
            foreach (\App\Models\LabOrder::whereIn('visit_id', $visitIds)->where('status', '!=', 'cancelled')->get() as $o) {
                $final = $o->status === 'validated';
                $rows->push(['visit_id' => $o->visit_id, 'kind' => 'Lab', 'name' => $o->test_name, 'status' => $final ? 'Divalidasi' : ($o->status === 'resulted' ? 'Menunggu validasi' : $o->status_label),
                    'text' => $final ? trim($o->result_value.($o->result_components ? '' : ' '.$o->unit)) : null, 'components' => $final ? ($o->result_components ?? []) : [], 'ref' => $o->result_components ? null : $o->ref_range, 'flag' => $final ? $o->result_flag : null, 'corrected' => $o->corrected, 'final' => $final, 'versions' => $final ? ($o->versions ?? []) : []]);
            }
        }
        if ($mods->isEnabled('Radiology')) {
            foreach (\App\Models\RadOrder::whereIn('visit_id', $visitIds)->where('status', '!=', 'cancelled')->get() as $o) {
                $final = $o->status === 'done';
                $rows->push(['visit_id' => $o->visit_id, 'kind' => 'Radiologi', 'name' => $o->exam_name, 'status' => $o->status_label,
                    'text' => $final ? 'Temuan: '.$o->findings.' · Kesan: '.$o->impression : null, 'ref' => null, 'flag' => null, 'corrected' => $o->corrected, 'final' => $final, 'versions' => $final ? ($o->versions ?? []) : []]);
            }
        }
        if ($finalOnly) {
            $rows = $rows->where('final', true);
        }

        return $rows->groupBy('visit_id');
    }

    /** Tindakan dicatat dengan pelaksana = dokter yang login. */
    private static function performed(array $r): array
    {
        return ['tariff_id' => $r['tariff_id'], 'qty' => max(1, (int) ($r['qty'] ?? 1)), 'performer_id' => auth()->id(), 'performer_name' => auth()->user()?->name];
    }

    /** Nama alergi yang cocok dengan obat (mis. alergi "Amoksisilin" vs obat "Amoksisilin 500 mg"), atau null. */
    public static function allergyHit(string $allergies, string $drug): ?string
    {
        $drug = mb_strtolower($drug);
        foreach (preg_split('/[,;\/\n]+/', $allergies) as $a) {
            $a = trim($a);
            $key = mb_strtolower(preg_replace('/^(alergi|obat)\s+/i', '', $a));
            if (mb_strlen($key) >= 3 && ! in_array($key, ['tidak ada', 'tidak', 'nihil', '-'], true) && str_contains($drug, $key)) {
                return $a;
            }
        }

        return null;
    }

    /** Dokter hanya boleh membuka pasien di antriannya sendiri (D12, D16). Percobaan ditolak dan dicatat (C37). */
    private function guard(Visit $visit): void
    {
        $user = auth()->user();
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        if ($user->role === 'doctor' && $visit->doctor_id !== null && (int) $visit->doctor_id !== (int) $user->id) {
            self::auditAccess($visit, 'emr_access_denied');
            abort(403, 'Pasien ini ada di antrian dokter lain.');
        }
    }

    private static function auditAccess(Visit $visit, string $action): void
    {
        $actor = auth()->user();
        DB::table('audit_logs')->insert(['sync_uuid' => (string) \Illuminate\Support\Str::uuid(), 'actor_sync_uuid' => $actor?->sync_uuid, 'user_id' => $actor?->id,
            'outlet_id' => $visit->outlet_id, 'entity' => 'visits', 'entity_id' => (string) $visit->id, 'action' => $action,
            'changes' => json_encode(['queue_code' => $visit->queue_code], JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    /** "J06.9 · ISPA", "J06.9 ISPA", "j06.9" → ['icd10' => 'J06.9', 'name' => ...]. Null bila bukan kode ICD-10. */
    public static function parseDiagnosis(string $text): ?array
    {
        if (! preg_match('/^\s*([A-Z]\d{2}(?:\.\d{1,2})?)\s*(?:[·\-–:]\s*)?(.*)$/iu', $text, $m)) {
            return null;
        }
        $code = strtoupper($m[1]);
        $name = trim($m[2]) ?: (config('icd10')[$code] ?? '');

        return ['icd10' => $code, 'name' => $name];
    }
}
