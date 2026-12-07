<?php

namespace App\Modules\Registration\Http;

use App\Core\Emr\ReferralService as RS;
use App\Core\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Spec Rujukan 5.2–5.3, 11–12: daftar rujukan di pendaftaran, penyerahan, cetak. */
class ReferralController extends Controller
{
    public const FILTERS = ['ready' => 'Siap diambil', 'awaiting_payment' => 'Menunggu pembayaran', 'awaiting_bpjs' => 'Menunggu nomor rujukan', 'handed' => 'Sudah diserahkan (hari ini)'];

    public function index(Request $request)
    {
        $f = array_key_exists($request->query('f'), self::FILTERS) ? $request->query('f') : 'ready';
        $q = Referral::with('patient', 'visit', 'doctor')->where('outlet_id', CurrentOutlet::id())->latest();
        match ($f) {
            'ready' => $q->whereIn('status', Referral::HANDABLE),
            'handed' => $q->whereIn('status', ['handed', 'handed_revision', 'registered'])->whereDate('updated_at', today()),
            default => $q->where('status', $f),
        };

        return view('registration::referrals.index', ['list' => $q->get(), 'f' => $f]);
    }

    private function own(Referral $r): void
    {
        abort_unless($r->outlet_id === CurrentOutlet::id(), 404);
    }

    public function handOver(Request $request, Referral $referral)
    {
        $this->own($referral);
        RS::handOver($referral, $request->only('ticket', 'birth_date', 'picker', 'picker_name', 'picker_relation'), $request->user());

        return redirect()->route('referrals.print', $referral)->with('status', 'Surat diserahkan.');
    }

    public function copy(Request $request, Referral $referral)
    {
        $this->own($referral);
        $n = RS::copy($referral, $request->user());

        return redirect()->route('referrals.print', ['referral' => $referral, 'copy' => $n]);
    }

    /** Halaman cetak: tidak mencatat apa pun; asli/salinan ditentukan oleh aksi sebelumnya. */
    public function print(Request $request, Referral $referral)
    {
        $this->own($referral);
        abort_unless($referral->kind === 'keluar' && $referral->original_printed_at, 404);
        $copy = (int) $request->query('copy', 0);
        abort_if($copy > $referral->copies, 404);

        return view('registration::referrals.print', ['r' => $referral->load('patient', 'visit', 'doctor'), 'copy' => $copy, 'outlet' => CurrentOutlet::get()]);
    }

    public function bpjs(Request $request, Referral $referral)
    {
        $this->own($referral);
        RS::setBpjsNumber($referral, $request->input('bpjs_no'), $request->user());

        return back()->with('status', 'Nomor rujukan BPJS tersimpan.');
    }

    public function registerInternal(Request $request, Referral $referral)
    {
        $this->own($referral);
        $v = RS::registerInternal($referral, $request->user());

        return redirect()->route('visits.show', $v)->with('status', "Pasien didaftarkan ke {$v->poli} dengan tiket {$v->queue_code}.");
    }

    public function backScan(Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id() && ! empty($visit->back_referral['scan']), 404);

        return Storage::disk('local')->response($visit->back_referral['scan']);
    }

    /** QR verifikasi (PT-3): halaman publik minimal, nama disamarkan. */
    public function verify(string $token)
    {
        $r = Referral::with('patient', 'doctor')->where('verify_token', $token)->firstOrFail();
        $mask = collect(preg_split('/\s+/', trim($r->patient->name)))->map(fn ($w) => mb_substr($w, 0, 1).str_repeat('*', max(2, mb_strlen($w) - 1)))->join(' ');

        return view('registration::referrals.verify', ['r' => $r, 'mask' => $mask, 'outlet' => \App\Models\Outlet::find($r->outlet_id)]);
    }
}
