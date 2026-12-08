<?php

namespace App\Modules\Organization\Http;

use App\Models\Outlet;
use App\Models\SatusehatSubmission;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    private function outlet(Request $request): ?Outlet
    {
        $key = $request->header('X-Outlet-Key');

        return $key ? Outlet::where('sync_key_hash', Outlet::hashToken($key))->where('status', 'active')->first() : null;
    }

    public function ping(Request $request)
    {
        $outlet = $this->outlet($request);
        abort_unless($outlet, 401);
        $outlet->update(['last_seen_at' => now()]);

        return response()->json(['ok' => true, 'time' => now()->toIso8601String()]);
    }

    /** Outlet menarik data master (tarif, obat, aturan cover, distribusi untuk outlet itu) yang berubah sejak waktu tertentu. */
    public function pull(Request $request)
    {
        $outlet = $this->outlet($request);
        abort_unless($outlet, 401);
        $since = $request->query('since') ? \Illuminate\Support\Carbon::parse($request->query('since')) : null;

        $out = [];
        foreach (\App\Core\Sync\DownTables::all() as $table) {
            if ($table === 'users') {
                $out['users'] = DB::table('users')->where('account_type', 'OUTLET')->where('outlet_id', $outlet->id)->orderBy('updated_at')->get()->map(fn ($r) => (array) $r)->all();
                continue;
            }
            if ($table === 'password_reset_audits') {
                $out['password_reset_audits'] = DB::table('password_reset_audits')
                    ->join('users', 'users.id', '=', 'password_reset_audits.user_id')
                    ->where('users.account_type', 'OUTLET')->where('users.outlet_id', $outlet->id)
                    ->select('password_reset_audits.*')->get()->map(fn ($r) => (array) $r)->all();
                continue;
            }
            $q = DB::table($table)->orderBy('updated_at')->limit(1000);
            if ($since) {
                $q->where('updated_at', '>', $since);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'outlet_id')) {
                $q->where(fn ($w) => $w->whereNull('outlet_id')->orWhere('outlet_id', $outlet->id));
            }
            $out[$table] = $q->get()->map(fn ($r) => (array) $r)->all();
        }
        $outlet->update(['last_seen_at' => now()]);

        return response()->json(['time' => now()->toIso8601String(), 'tables' => $out]);
    }

    /** Menerima batch dari sync_outbox lokal. Idempotent: (outlet, entity, id, version) unik. */
    public function push(Request $request)
    {
        $outlet = $this->outlet($request);
        abort_unless($outlet, 401);

        $records = $request->validate([
            'records' => 'required|array|max:200',
            'records.*.entity' => 'required|string',
            'records.*.entity_id' => 'required|string',
            'records.*.version' => 'required|integer',
            'records.*.payload' => 'required|array',
        ])['records'];
        // Spec Integrasi §8: terakhir sinkron per jenis data + "data lengkap sampai" saat antrean outlet kosong.
        \App\Core\Integration\IntegrationService::recordPush($outlet, array_column($records, 'entity'), $request->has('outbox_pending') ? (int) $request->input('outbox_pending') : 0);

        $accepted = [];
        DB::transaction(function () use ($records, $outlet, &$accepted) {
            foreach ($records as $r) {
                $inserted = DB::table('sync_inbox')->insertOrIgnore([
                    'outlet_id' => $outlet->id,
                    'entity' => $r['entity'],
                    'entity_id' => $r['entity_id'],
                    'version' => $r['version'],
                    'payload' => json_encode($r['payload']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $accepted[] = ['entity' => $r['entity'], 'entity_id' => $r['entity_id'], 'version' => $r['version']];

                try {
                    if ($r['entity'] === 'password_reset_audits' && (string) ($r['payload']['outlet_id'] ?? $outlet->id) === (string) $outlet->id) {
                        $audit = $r['payload'];
                        $target = DB::table('users')->where('sync_uuid', $audit['user_sync_uuid'] ?? '')->first();
                        $actor = DB::table('users')->where('sync_uuid', $audit['actor_sync_uuid'] ?? '')->first();
                        if ($target) {
                            $audit['user_id'] = $target->id;
                            $audit['actor_id'] = $actor?->id;
                            unset($audit['id'], $audit['outlet_id']);
                            DB::table('password_reset_audits')->insertOrIgnore($audit);
                        }
                    } elseif ($r['entity'] === 'audit_logs' && (string) ($r['payload']['outlet_id'] ?? '') === (string) $outlet->id) {
                        $audit = $r['payload'];
                        $actor = DB::table('users')->where('sync_uuid', $audit['actor_sync_uuid'] ?? '')->first();
                        if ($actor) {
                            $audit['user_id'] = $actor->id;
                            unset($audit['id']);
                            DB::table('audit_logs')->insertOrIgnore($audit);
                        }
                    } elseif ($r['entity'] === 'users' && ($r['payload']['account_type'] ?? 'OUTLET') === 'OUTLET' && ($r['payload']['outlet_id'] ?? null) === $outlet->id) {
                        $existingUser = DB::table('users')->where('sync_uuid', $r['payload']['sync_uuid'] ?? '')->first()
                            ?? DB::table('users')->where('email', $r['payload']['email'] ?? '')->first();
                        if ($existingUser && ($existingUser->password_changed_at ?? null) && ($r['payload']['password_changed_at'] ?? null) && $existingUser->password_changed_at >= $r['payload']['password_changed_at']) {
                            $r['payload']['password'] = $existingUser->password;
                            $r['payload']['password_changed_at'] = $existingUser->password_changed_at;
                            $r['payload']['must_change_password'] = $existingUser->must_change_password;
                            $r['payload']['failed_login_attempts'] = $existingUser->failed_login_attempts;
                            $r['payload']['is_locked'] = $existingUser->is_locked;
                        }
                        $columns = array_flip(\Illuminate\Support\Facades\Schema::getColumnListing('users'));
                        $userData = array_intersect_key($r['payload'], $columns);
                        if ($existingUser) {
                            $userData = array_intersect_key($userData, array_flip(['sync_uuid', 'name', 'contact', 'password', 'must_change_password', 'failed_login_attempts', 'is_locked', 'password_changed_at', 'updated_at']));
                            $userData['id'] = $existingUser->id;
                            DB::table('users')->updateOrInsert(['id' => $existingUser->id], $userData);
                        } else {
                            unset($userData['id']);
                            DB::table('users')->insert($userData);
                        }
                    } else {
                        \App\Core\Sync\UpApplier::apply($r['entity'], $r['payload'], (int) $r['version']);
                    }
                } catch (\Throwable $e) {
                    report($e);   // satu record bermasalah tidak boleh menahan seluruh batch
                }

                // Alur SATUSEHAT: kunjungan selesai di lokal -> antrian cloud -> SATUSEHAT
                if ($inserted && $r['entity'] === 'encounters' && ($r['payload']['status'] ?? null) === 'finished') {
                    $s = SatusehatSubmission::firstOrCreate(
                        ['outlet_id' => $outlet->id, 'source_type' => 'encounter', 'source_id' => $r['entity_id'], 'source_version' => $r['version']],
                        ['payload' => $r['payload'], 'status' => SatusehatSubmission::PENDING]
                    );
                    if ($s->wasRecentlyCreated) {
                        \App\Modules\Satusehat\Jobs\SubmitToSatusehat::dispatch($s->id);
                    }
                }
            }
        });
        try {
            \App\Core\Finance\AutoJournal::run(); // Spec Keuangan: jurnal otomatis langsung saat data tersinkron
        } catch (\Throwable $e) {
            report($e);
        }
        $outlet->update(['last_seen_at' => now()]);

        return response()->json(['accepted' => $accepted]);
    }

    /**
     * Cari pasien lintas cabang lewat NIK. HANYA data induk + ringkasan kunjungan (tanpa isi klinis).
     * Isi rekam medis tidak pernah dikirim lintas cabang tanpa keputusan kebijakan/persetujuan pasien.
     */
    public function patientLookup(Request $request)
    {
        abort_unless($this->outlet($request), 401);
        $nik = $request->validate(['nik' => 'required|digits:16'])['nik'];
        $p = DB::table('patients')->where('nik', $nik)->first();
        if (! $p) {
            return response()->json(['found' => false]);
        }
        $visits = DB::table('visits')->where('patient_id', $p->id)->orderByDesc('visit_date')->limit(10)->get(['outlet_id', 'visit_date', 'poli']);
        $names = DB::table('outlets')->pluck('name', 'id');

        return response()->json(['found' => true,
            'patient' => ['name' => $p->name, 'nik' => $p->nik, 'birth_date' => $p->birth_date, 'sex' => $p->sex, 'phone' => $p->phone, 'address' => $p->address, 'allergies' => $p->allergies, 'ihs_number' => $p->ihs_number],
            'visits' => $visits->map(fn ($v) => ['outlet' => $names[$v->outlet_id] ?? '-', 'date' => $v->visit_date, 'poli' => $v->poli])->all()]);
    }
}
