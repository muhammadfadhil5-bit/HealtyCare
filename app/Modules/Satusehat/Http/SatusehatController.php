<?php

namespace App\Modules\Satusehat\Http;

use App\Models\SatusehatSubmission;
use App\Modules\Satusehat\Jobs\SubmitToSatusehat;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SatusehatController extends Controller
{
    /** Halaman depan: kartu ke antrean pengiriman (per status) dan kredensial. */
    public function home()
    {
        $c = SatusehatSubmission::query()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $cards = [
            ['Semua pengiriman', $c->sum().' data dikirim outlet', route('satusehat.index')],
            ['Menunggu & diproses', ($c['PENDING'] ?? 0) + ($c['PROCESSING'] ?? 0).' dalam antrean', route('satusehat.index', ['status' => 'PENDING'])],
            ['Terkirim', ($c['SENT'] ?? 0).' berhasil', route('satusehat.index', ['status' => 'SENT'])],
            ['Gagal', ($c['FAILED'] ?? 0).' perlu dikirim ulang', route('satusehat.index', ['status' => 'FAILED'])],
            ['Perlu dicek', ($c['NEEDS_ATTENTION'] ?? 0).' data perlu diperbaiki', route('satusehat.index', ['status' => 'NEEDS_ATTENTION'])],
        ];
        if (auth()->user()->can('outlets.manage')) {
            $cards[] = ['Kredensial', 'Client ID & secret SATUSEHAT per outlet', route('satusehat.credentials')];
        }

        return view('satusehat::home', ['cards' => $cards]);
    }

    public function index(Request $request)
    {
        $q = SatusehatSubmission::with('outlet')->latest();
        if ($request->filled('status')) {
            $q->where('status', $request->string('status'));
        }

        return view('satusehat::index', [
            'submissions' => $q->limit(100)->get(),
            'counts' => SatusehatSubmission::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function retry(SatusehatSubmission $submission)
    {
        abort_if($submission->status === SatusehatSubmission::SENT, 422, 'Sudah terkirim.');
        $submission->update(['status' => SatusehatSubmission::PENDING, 'attempts' => 0, 'last_error' => null]);
        SubmitToSatusehat::dispatch($submission->id);

        return back()->with('status', 'Pengiriman diulang.');
    }

    public function credentials()
    {
        $orgs = \App\Models\Organization::orderBy('name')->get();
        $has = \App\Models\SatusehatCredential::pluck('environment', 'organization_id');

        return view('satusehat::credentials', ['orgs' => $orgs, 'has' => $has]);
    }

    /** Rahasia tidak pernah ditampilkan lagi. Kosongkan client secret untuk mempertahankan yang lama. */
    public function saveCredentials(Request $request)
    {
        $d = $request->validate(['organization_id' => 'required|exists:organizations,id', 'environment' => 'required|in:sandbox,production', 'client_id' => 'required|string|max:200', 'client_secret' => 'nullable|string|max:300', 'organization_ihs_id' => 'required|string|max:100']);
        $cred = \App\Models\SatusehatCredential::firstOrNew(['organization_id' => $d['organization_id']]);
        abort_if(! $cred->exists && empty($d['client_secret']), 422, 'Client secret wajib diisi untuk kredensial baru.');
        $cred->fill(['environment' => $d['environment'], 'client_id' => $d['client_id'], 'organization_ihs_id' => $d['organization_ihs_id']]);
        if (! empty($d['client_secret'])) {
            $cred->client_secret = $d['client_secret'];
        }
        $cred->save();
        \Illuminate\Support\Facades\Cache::forget('satusehat.token.'.$cred->id);

        return back()->with('status', 'Kredensial disimpan.');
    }
}
