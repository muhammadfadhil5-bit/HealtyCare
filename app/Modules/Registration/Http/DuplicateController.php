<?php

namespace App\Modules\Registration\Http;

use App\Core\Sync\PatientMatcher;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Spec Sinkronisasi §9: calon pasien ganda di Pendaftaran outlet asal (Gabung / Bukan orang yang sama / Batal gabung). */
class DuplicateController extends Controller
{
    public const MSG_ONLINE = 'Fitur ini hanya bisa digunakan saat terhubung ke pusat.';

    private function local(): bool
    {
        return config('erp.mode') === 'local';
    }

    private function cloud(string $method, string $path, array $data = [])
    {
        $o = Outlet::current();

        return Http::withHeaders(['X-Outlet-Key' => $o?->sync_key, 'X-App-Version' => config('erp.version')])->acceptJson()->timeout(10)
            ->{$method}(rtrim((string) config('erp.cloud_url'), '/').'/api/sync/'.$path, $data);
    }

    public function index(Request $request)
    {
        $error = null;
        $rows = collect();
        if ($this->local()) {
            try {
                $res = $this->cloud('get', 'duplicates');
                $res->successful() ? $rows = collect($res->json('rows', []))->map(fn ($r) => (object) $r) : $error = self::MSG_ONLINE;
            } catch (\Throwable) {
                $error = self::MSG_ONLINE;
            }
        } else {
            $rows = PatientMatcher::pending($request->user()->outlet_id);
        }

        return view('registration::patients.duplicates', compact('rows', 'error'));
    }

    public function decide(Request $request, string $id)
    {
        $action = $request->validate(['action' => 'required|in:merge,reject,undo'])['action'];
        if ($this->local()) {
            try {
                $res = $this->cloud('post', 'duplicates/'.$id, ['action' => $action, 'user_sync_uuid' => $request->user()->sync_uuid]);
            } catch (\Throwable) {
                return back()->withErrors(['dup' => self::MSG_ONLINE]);
            }
            if (! $res->successful()) {
                return back()->withErrors(['dup' => $res->json('message') ?: self::MSG_ONLINE]);
            }
        } else {
            $user = $request->user();
            abort_unless(! $user->outlet_id || DB::table('patient_duplicates')->where('id', $id)->where('outlet_id', $user->outlet_id)->exists(), 403, 'Hanya Pendaftaran outlet asal pasien.');
            match ($action) {
                'merge' => PatientMatcher::merge($id, $user->id),
                'reject' => PatientMatcher::reject($id, $user->id),
                'undo' => PatientMatcher::undo($id, $user->id),
            };
        }

        return back()->with('status', ['merge' => 'Pasien digabung.', 'reject' => 'Ditandai bukan orang yang sama.', 'undo' => 'Penggabungan dibatalkan.'][$action]);
    }
}
