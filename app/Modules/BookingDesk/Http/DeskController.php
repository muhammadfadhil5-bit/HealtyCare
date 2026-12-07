<?php

namespace App\Modules\BookingDesk\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\VisitRegistrar;
use App\Core\Support\PageSize;
use App\Models\Booking;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** K04: booking online menjadi kunjungan outlet, dengan identitas pasien dan operasi idempoten. */
class DeskController extends Controller
{
    /**
     * K04 Booking Hari Ini: hanya booking tanggal hari ini di outlet ini.
     * Pencarian kode yang cocok dengan booking tanggal lain / cabang lain diberi pesan (spec bagian 8).
     */
    public function index(Request $request)
    {
        $term = trim((string) $request->query('q'));
        $showAll = $request->boolean('all');
        $query = Booking::where('outlet_id', CurrentOutlet::id());
        if (! $showAll) $query->whereDate('visit_date', today());
        if ($term !== '') {
            $query->where(fn ($q) => $q->where('booking_code', $term)->orWhere('patient_name', 'like', "%$term%")
                ->orWhere('nik', $term)->orWhere('identity_number', $term));
        }
        $bookings = $query->orderBy('visit_date')->orderBy('visit_time')->paginate(PageSize::from($request))->withQueryString();

        $notice = null;
        if ($term !== '' && $bookings->total() === 0) {
            $other = Booking::with('outlet')->where(fn ($q) => $q->where('booking_code', $term)->orWhere('nik', $term)->orWhere('identity_number', $term))->latest('visit_date')->first();
            if ($other && $other->outlet_id !== CurrentOutlet::id()) {
                $notice = ['type' => 'other_outlet', 'booking' => $other, 'text' => 'Booking '.($other->booking_code ?: $term).' untuk cabang '.($other->outlet?->name ?? 'lain').'. Check-in hanya bisa di cabang tujuan.'];
            } elseif ($other && ! $other->visit_date->isToday()) {
                $notice = ['type' => 'other_date', 'booking' => $other, 'text' => 'Booking '.($other->booking_code ?: $term).' untuk tanggal '.$other->visit_date->translatedFormat('d F Y').'. Check-in hanya bisa pada tanggal booking.'];
            } else {
                $notice = ['type' => 'not_found', 'booking' => null, 'text' => self::NOT_FOUND];
            }
        }

        return view('bookingdesk::index', [
            'bookings' => $bookings, 'polis' => CurrentOutlet::polis(), 'payers' => config('erp.payers'),
            'q' => $term, 'showAll' => $showAll, 'notice' => $notice,
        ]);
    }

    public const NOT_FOUND = 'Kode booking tidak ditemukan untuk hari ini di cabang ini. Cek kode, atau daftarkan sebagai pasien walk-in.';

    /** K04 Check-in: Diterima cabang → Hadir, hanya untuk booking hari ini di outlet ini. */
    public function checkIn(Booking $booking)
    {
        $this->assertCheckInAllowed($booking);
        DB::transaction(function () use ($booking) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertCheckInAllowed($locked);
            $locked->transitionTo('hadir', 'outlet', ['by' => auth()->id()]);
        });

        return redirect()->route('bookingdesk.register.form', $booking)->with('status', 'Pasien '.$booking->patient_name.' sudah check-in.');
    }

    private function assertCheckInAllowed(Booking $booking): void
    {
        abort_unless($booking->outlet_id === CurrentOutlet::id(), 404);
        abort_unless($booking->visit_date->isToday(), 409, 'Booking untuk tanggal '.$booking->visit_date->translatedFormat('d F Y').'. Check-in hanya bisa pada tanggal booking.');
        abort_if($booking->status === 'dipesan', 409, 'Booking belum diterima cabang. Tunggu sinkronisasi selesai, atau daftarkan sebagai pasien walk-in.');
        abort_unless($booking->status === 'diterima', 409, 'Booking berstatus '.(Booking::STATUSES[$booking->status] ?? $booking->status).' dan tidak bisa check-in.');
    }

    public function registerForm(Request $request, Booking $booking)
    {
        abort_unless($booking->outlet_id === CurrentOutlet::id(), 404);
        if ($booking->visit_id) return redirect()->route('visits.show', $booking->visit_id)->with('status', 'Booking ini sudah menjadi kunjungan.');
        abort_unless($booking->status === 'hadir' && $booking->visit_date->isToday(), 409, 'Klik Check-in di Booking Hari Ini sebelum menjadikan kunjungan.');

        $patients = $this->matchingPatients($booking);
        $term = trim((string) $request->query('patient_q'));
        if ($term !== '') $patients = $patients->concat($this->manualPatients($term))->unique('id')->values();
        $exactMatches = $patients->filter(fn ($patient) => $this->exactMatch($booking, $patient))->values();
        $guardianAmbiguous = $booking->identity_type === 'NIK_WALI' && $patients->filter(fn ($patient) =>
            $patient->guardian_nik === ($booking->guardian_nik ?: $booking->identity_number)
            && $patient->birth_date?->toDateString() === $booking->birth_date?->toDateString()
        )->count() > 1;
        $automatic = $exactMatches->count() === 1 && ! $guardianAmbiguous;

        return view('bookingdesk::register', [
            'booking' => $booking, 'patients' => $patients, 'automaticPatient' => $automatic ? $exactMatches->first() : null,
            'polis' => CurrentOutlet::polis(), 'payers' => config('erp.payers'),
            'suggestedPoli' => $booking->poli && array_key_exists($booking->poli, CurrentOutlet::polis()) ? $booking->poli : (array_key_exists($booking->service, CurrentOutlet::polis()) ? $booking->service : (['rawat_jalan' => 'umum', 'poli_gigi' => 'gigi'][$booking->service] ?? array_key_first(CurrentOutlet::polis()))),
            'patientSearch' => $term,
        ]);
    }

    public function register(Request $request, Booking $booking)
    {
        abort_unless($booking->outlet_id === CurrentOutlet::id(), 404);
        $d = $request->validate([
            'patient_name' => 'required|string|max:150', 'identity_type' => 'required|in:NIK,NIK_WALI,PASPOR',
            'identity_number' => 'required|string|max:40', 'guardian_nik' => 'nullable|digits:16',
            'birth_date' => 'required|date|before_or_equal:today', 'sex' => 'required|in:L,P',
            'phone' => 'nullable|string|max:30', 'address' => 'nullable|string|max:500',
            'poli' => 'required|in:'.implode(',', array_keys(CurrentOutlet::polis())),
            'payer_type' => 'required|in:'.implode(',', array_keys(config('erp.payers'))),
            'patient_action' => 'required|in:existing,new', 'patient_id' => 'required_if:patient_action,existing|nullable|uuid|exists:patients,id', 'patient_lookup' => 'nullable|string|max:80',
            'payer_verification' => 'nullable|in:verified,pending,rejected', 'payer_note' => 'nullable|string|max:300',
        ]);
        if ($d['identity_type'] === 'NIK') validator($d, ['identity_number' => 'digits:16'])->validate();
        if ($d['identity_type'] === 'NIK_WALI') {
            validator($d, ['identity_number' => 'digits:16'])->validate();
            $d['guardian_nik'] = $d['identity_number'];
        }
        if ($d['identity_type'] === 'PASPOR') validator($d, ['identity_number' => 'alpha_num'])->validate();
        $outlet = CurrentOutlet::get();
        // U04: Pasien Baru dengan NIK yang sudah terdaftar ditolak dan pasien yang ada ditampilkan.
        if ($d['patient_action'] === 'new' && $d['identity_type'] === 'NIK' && ($existing = Patient::where('nik', $d['identity_number'])->first())) {
            return back()->withInput(['patient_lookup' => $existing->mrn] + $request->except('patient_action'))
                ->withErrors(['patient_action' => "NIK sudah terdaftar atas nama {$existing->name} ({$existing->mrn}). Pilih pasien lama tersebut."])
                ->with('existing_patient_id', $existing->id);
        }

        $visit = DB::transaction(function () use ($booking, $d, $outlet) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            // Satu booking hanya menghasilkan satu kunjungan (idempoten saat tombol ditekan dua kali).
            if ($locked->visit_id) return Visit::findOrFail($locked->visit_id);
            abort_unless($locked->outlet_id === $outlet->id && $locked->status === 'hadir' && $locked->visit_date->isToday(), 409, 'Klik Check-in di Booking Hari Ini sebelum menjadikan kunjungan.');

            if ($d['patient_action'] === 'existing') {
                $patient = Patient::whereKey($d['patient_id'])->where('is_active', true)->firstOrFail();
                $candidates = $this->matchingPatients($locked);
                if ($d['patient_lookup'] ?? '') $candidates = $candidates->concat($this->manualPatients($d['patient_lookup']))->unique('id');
                abort_unless($candidates->contains('id', $patient->id), 422, 'Pasien yang dipilih tidak ditemukan dari NIK, No. RM, No. BPJS, atau identitas booking.');
            } else {
                $outletId = $outlet->id;
                $patient = Patient::create([
                    'outlet_id' => $outletId, 'name' => $d['patient_name'],
                    'nik' => $d['identity_type'] === 'NIK' ? $d['identity_number'] : null,
                    'identity_type' => $d['identity_type'], 'identity_number' => $d['identity_number'],
                    'guardian_nik' => $d['guardian_nik'] ?? ($d['identity_type'] === 'NIK_WALI' ? $d['identity_number'] : null),
                    'passport_no' => $d['identity_type'] === 'PASPOR' ? $d['identity_number'] : null,
                    'phone' => $d['phone'] ?? null, 'address' => $d['address'] ?? null, 'birth_date' => $d['birth_date'], 'sex' => $d['sex'],
                    'mrn' => $outlet->code.'-'.str_pad((string) CurrentOutlet::next('mrn:'.$outlet->id), 6, '0', STR_PAD_LEFT),
                ]);
            }

            $visitDate = $locked->visit_date->toDateString();
            $masterData = $d['patient_action'] === 'existing' ? [
                'patient_name' => $patient->name,
                'identity_type' => $patient->identity_type,
                'identity_number' => $patient->identity_number ?: $patient->nik ?: $patient->passport_no,
                'guardian_nik' => $patient->guardian_nik,
                'birth_date' => $patient->birth_date?->toDateString(),
                'sex' => $patient->sex,
                'phone' => $patient->phone,
                'address' => $patient->address,
            ] : array_intersect_key($d, array_flip(['patient_name', 'identity_type', 'identity_number', 'guardian_nik', 'birth_date', 'sex', 'phone', 'address']));
            $visit = VisitRegistrar::register($patient, [
                'visit_date' => $visitDate, 'poli' => $d['poli'], 'payer_type' => $d['payer_type'], 'payer_note' => $d['payer_note'] ?? null,
                'doctor_id' => User::where('role', 'doctor')->where('name', $locked->doctor_name)->value('id'), 'complaint' => $locked->complaint,
                'registration_data' => $masterData + ['doctor_name' => $locked->doctor_name, 'booking_code' => $locked->booking_code, 'booking_id' => $locked->id],
            ], $d['payer_verification'] ?? null);
            $locked->update(['visit_id' => $visit->id]);

            return $visit;
        });

        $redirect = redirect()->route('visits.show', $visit)->with('print_ticket', true)
            ->with('status', 'Kunjungan dibuat. Nomor antrian '.$visit->queue_code.' masuk Antrian Triase.');
        $duplicate = \App\Modules\Registration\Http\VisitController::duplicateWarning($visit);

        return $duplicate ? $redirect->with('warning', $duplicate) : $redirect;
    }

    public function cancel(Request $request, Booking $booking)
    {
        $reason = trim($request->validate(['reason' => 'required|string|max:300'])['reason']);
        abort_unless($booking->outlet_id === CurrentOutlet::id(), 404);
        DB::transaction(function () use ($booking, $reason) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->visit_id, 409, 'Booking sudah menjadi kunjungan. Batalkan kunjungannya dari Detail Kunjungan.');
            $locked->transitionTo('batal', 'outlet', ['reason' => $reason, 'by' => auth()->id()]);
        });

        return back()->with('status', 'Status booking diperbarui menjadi dibatalkan.');
    }

    private function matchingPatients(Booking $booking)
    {
        return match ($booking->identity_type) {
            'NIK' => Patient::where('is_active', true)->where(fn ($query) => $query->where('nik', $booking->identity_number)->orWhere(fn ($w) => $w->where('identity_type', 'NIK')->where('identity_number', $booking->identity_number)))->limit(20)->get(),
            'NIK_WALI' => Patient::where('is_active', true)->where('guardian_nik', $booking->guardian_nik ?: $booking->identity_number)->limit(20)->get(),
            'PASPOR' => Patient::where('is_active', true)->where(fn ($q) => $q->where('passport_no', $booking->identity_number)->orWhere(fn ($w) => $w->where('identity_type', 'PASPOR')->where('identity_number', $booking->identity_number)))->limit(20)->get(),
            default => collect(),
        };
    }

    private function manualPatients(string $term)
    {
        return Patient::where('is_active', true)->where(function ($query) use ($term) {
            $query->where('nik', $term)->orWhere('mrn', $term)->orWhere('identity_number', $term)->orWhere('guardian_nik', $term)
                ->orWhere('passport_no', $term);
        })->orWhereHas('payers', fn ($query) => $query->where('policy_no', $term))->limit(20)->get();
    }

    private function exactMatch(Booking $booking, Patient $patient): bool
    {
        if (! $booking->birth_date || $patient->birth_date?->toDateString() !== $booking->birth_date->toDateString()) return false;
        if ($booking->identity_type === 'NIK') return true;
        return mb_strtolower(trim($patient->name)) === mb_strtolower(trim($booking->patient_name));
    }
}
