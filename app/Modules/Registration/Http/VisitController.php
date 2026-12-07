<?php

namespace App\Modules\Registration\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\PayerVerifier;
use App\Core\Queue\VisitRegistrar;
use App\Core\Support\PageSize;
use App\Models\Entity;
use App\Models\Patient;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class VisitController extends Controller
{
    /** K01 Pendaftaran Baru (walk-in): kunjungan Menunggu triase, kuota walk-in berkurang 1. */
    public function store(Request $request, Patient $patient)
    {
        abort_unless($patient->is_active, 422, 'Pasien nonaktif.');
        $polis = CurrentOutlet::polis();
        $data = $request->validate([
            'poli' => 'required|in:'.implode(',', array_keys($polis)),
            'doctor_id' => 'nullable|exists:users,id',
            'payer_type' => 'required|in:'.implode(',', array_keys(config('erp.payers'))),
            'payer_verification' => 'nullable|in:verified,pending,rejected',
            'payer_note' => 'nullable|string|max:300',
            'complaint' => 'nullable|string|max:500',
        ]);

        $back = $this->backReferral($request); // Spec Rujukan 5.4 / RJ10
        if (VisitRegistrar::hasActiveVisit($patient, $data['poli'])) {
            return back()->withErrors(['poli' => 'Pasien masih punya kunjungan aktif di poli ini hari ini.']);
        }

        // [asumsi spec] Kuota walk-in habis: peringatan saja, petugas tetap bisa lanjut.
        $quotaWarning = $this->walkInQuotaWarning($data['poli']);
        $visit = VisitRegistrar::register($patient, $data, $data['payer_verification'] ?? null);
        if ($back) {
            $back['scan'] = $request->file('back_referral_scan')->store('back-referrals/'.$patient->id, 'local');
            $visit->update(['back_referral' => $back]);
        }
        $quotaWarning = trim(($quotaWarning ?? '').' '.(self::duplicateWarning($visit) ?? '')) ?: null;

        $redirect = redirect()->route('visits.show', $visit)->with('print_ticket', true)
            ->with('status', 'Nomor antrian '.$visit->queue_code.' untuk '.$patient->name.' masuk Antrian Triase.');

        return $quotaWarning ? $redirect->with('warning', $quotaWarning) : $redirect;
    }

    /** Rujuk balik: asal faskes (master), nomor, tanggal, dan scan wajib bila dicentang. */
    private function backReferral(Request $request): ?array
    {
        if (! $request->boolean('is_back_referral')) {
            return null;
        }
        $e = [];
        $f = \App\Models\Entity::for('facilities')->newQuery()->where('is_active', true)->find($request->input('back_referral.facility_id'));
        if (! $f) $e['back_referral.facility_id'] = 'Pilih asal RS / faskes rujuk balik.';
        if (blank($request->input('back_referral.number'))) $e['back_referral.number'] = 'Isi nomor surat rujuk balik.';
        if (blank($request->input('back_referral.date'))) $e['back_referral.date'] = 'Isi tanggal surat rujuk balik.';
        if (! $request->hasFile('back_referral_scan')) $e['back_referral_scan'] = 'Unggah scan surat rujuk balik.';
        elseif (! in_array(strtolower($request->file('back_referral_scan')->getClientOriginalExtension()), ['pdf', 'jpg', 'jpeg', 'png'], true)) $e['back_referral_scan'] = 'Scan harus PDF atau gambar (JPG/PNG).';
        if ($e) throw \Illuminate\Validation\ValidationException::withMessages($e);

        return ['facility_id' => $f->id, 'facility_name' => $f->name, 'number' => trim($request->input('back_referral.number')), 'date' => $request->input('back_referral.date')];
    }

    public function queue(Request $request)
    {
        $filters = $request->validate([
            'date' => 'nullable|date',
            'month' => 'nullable|integer|between:1,12',
            'year' => 'nullable|integer|between:2000,2100',
            'poli' => 'nullable|string|max:50',
            'status' => 'nullable|in:'.implode(',', array_keys(Visit::STATUS)),
        ]);
        $q = Visit::with('patient', 'doctor')->orderByDesc('visit_date')->orderBy('created_at');
        if (! empty($filters['date'])) $q->whereDate('visit_date', $filters['date']);
        else {
            if (! empty($filters['month'])) $q->whereMonth('visit_date', $filters['month']);
            if (! empty($filters['year'])) $q->whereYear('visit_date', $filters['year']);
            if (empty($filters['month']) && empty($filters['year'])) $q->whereDate('visit_date', today());
        }
        if (! empty($filters['poli'])) $q->where('poli', $filters['poli']);
        if (! empty($filters['status'])) $q->where('status', $filters['status']);

        return view('registration::queue', [
            'visits' => $q->paginate(PageSize::from($request))->withQueryString(),
            'polis' => CurrentOutlet::polis(), 'filters' => $filters,
            'years' => range((int) now()->year, (int) now()->year - 5),
        ]);
    }

    public function show(Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        $visit->load('patient', 'doctor', 'queueEntries', 'booking');

        return view('registration::visit-show', ['visit' => $visit, 'polis' => CurrentOutlet::polis(), 'payers' => config('erp.payers')]);
    }

    /** Tiket antrian (K01). Setiap cetak dicatat; cetakan kedua dan seterusnya bertanda cetak ulang. */
    public function ticket(Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        Visit::whereKey($visit->id)->increment('ticket_print_count');
        $visit->refresh()->load('patient', 'doctor');

        return view('registration::ticket', [
            'visit' => $visit, 'outlet' => CurrentOutlet::get(), 'polis' => CurrentOutlet::polis(),
            'doctorName' => $visit->doctor?->name ?? ($visit->registration_data['doctor_name'] ?? null),
        ]);
    }

    /** K05 Cek Kepesertaan dari form pendaftaran (JSON). */
    public function payerCheck(Request $request)
    {
        $data = $request->validate(['payer_type' => 'required|in:'.implode(',', array_keys(config('erp.payers'))), 'policy_no' => 'nullable|string|max:40']);

        return response()->json(PayerVerifier::check($data['payer_type'], $data['policy_no'] ?? null));
    }

    /** Catat hasil verifikasi penjamin yang menunggu (dari BPJS/asuransi) di Detail Kunjungan. */
    public function payerVerification(Request $request, Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        $data = $request->validate(['result' => 'required|in:verified,rejected', 'payer_note' => 'nullable|string|max:300']);
        abort_unless($visit->payer_requested && $visit->payer_status === 'pending', 409, 'Tidak ada penjamin yang menunggu verifikasi.');
        $visit->update(['payer_status' => $data['result'], 'payer_note' => $data['payer_note'] ?? $visit->payer_note]);

        return back()->with('status', $data['result'] === 'verified' ? 'Penjamin terverifikasi. Klik Ganti Penjamin untuk memakainya.' : 'Penjamin ditandai ditolak. Kunjungan tetap memakai penjamin Umum.');
    }

    /** K02/K05 Ganti Penjamin: Umum (sementara) → penjamin terverifikasi. Perubahan tercatat di audit. */
    public function switchPayer(Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        DB::transaction(function () use ($visit) {
            $locked = Visit::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->payer_requested && $locked->payer_status === 'verified', 409, 'Ganti Penjamin aktif setelah penjamin terverifikasi.');
            abort_if($locked->status === 'cancelled', 409, 'Kunjungan sudah dibatalkan.');
            $locked->update([
                'payer_type' => $locked->payer_requested, 'payer_requested' => null,
                'payer_note' => trim(($locked->payer_note ? $locked->payer_note.' · ' : '').'Penjamin diganti dari Umum oleh '.auth()->user()->name.' '.now()->format('d/m/Y H:i')),
            ]);
            // Spec Kasir K15: bagian penjamin dihitung ulang; bila sudah Lunas, kelebihan bayar diproses lewat Refund.
            if ($invoice = \App\Models\Invoice::where('visit_id', $locked->id)->where('status', '!=', 'void')->first()) {
                \App\Core\Billing\BillingService::recalc($invoice);
                \App\Core\Billing\CashierService::syncReceivables($invoice->fresh());
            }
        });

        return back()->with('status', 'Penjamin kunjungan diganti.');
    }

    public function cancel(Request $request, Visit $visit)
    {
        $data = $request->validate(['cancel_reason' => 'required|string|max:300']);
        abort_unless(in_array($visit->status, ['triage_waiting', 'registered'], true), 409, 'Hanya kunjungan yang belum diperiksa yang bisa dibatalkan.');
        $visit->update(['status' => 'cancelled', 'cancel_reason' => $data['cancel_reason']]);

        return back()->with('status', 'Kunjungan dibatalkan.');
    }

    /** Spec 4A: pasien Menunggu triase yang tidak ada di tempat → Tidak hadir, keluar dari antrean panggil. */
    public function noShow(Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        DB::transaction(function () use ($visit) {
            $locked = Visit::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'triage_waiting', 409, 'Tidak hadir hanya untuk kunjungan yang masih Menunggu triase.');
            $locked->update(['status' => 'no_show']);
        });

        return back()->with('status', 'Kunjungan '.$visit->queue_code.' ditandai Tidak hadir dan keluar dari antrean.');
    }

    /** Pertanyaan 18: peringatan bila pasien sudah punya kunjungan lain hari ini (poli berbeda). */
    public static function duplicateWarning(Visit $visit): ?string
    {
        $others = Visit::where('patient_id', $visit->patient_id)->whereDate('visit_date', $visit->visit_date)
            ->whereKeyNot($visit->id)->whereNotIn('status', ['cancelled', 'no_show'])->get();

        return $others->isEmpty() ? null : 'Perhatian: pasien ini sudah terdaftar hari ini dengan nomor '.$others->pluck('queue_code')->join(', ').'. Pastikan bukan pendaftaran ganda.';
    }

    private function walkInQuotaWarning(string $poli): ?string
    {
        $schedule = Entity::for('doctor_schedules')->newQuery()->where('outlet_id', CurrentOutlet::id())->where('poli', $poli)
            ->where('weekday', (string) today()->dayOfWeekIso)->where('is_active', true)->first();
        if (! $schedule || ! $schedule->quota_walkin) {
            return null;
        }
        $used = Visit::where('outlet_id', CurrentOutlet::id())->whereDate('visit_date', today())->where('poli', $poli)
            ->whereNotIn('status', ['cancelled', 'no_show'])->whereNull('registration_data->booking_code')->count();

        return $used >= (int) $schedule->quota_walkin ? "Kuota walk-in {$schedule->doctor_name} hari ini ({$schedule->quota_walkin}) sudah habis. Kunjungan tetap dibuat." : null;
    }
}
