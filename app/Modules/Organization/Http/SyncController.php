<?php

namespace App\Modules\Organization\Http;

use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class SyncController extends Controller
{
    public const MSG_TOKEN = 'Server outlet tidak dikenali. Hubungi IT untuk token baru.';

    private function outlet(Request $request): ?Outlet
    {
        $key = $request->header('X-Outlet-Key');

        return $key ? Outlet::where('sync_key_hash', Outlet::hashToken($key))->where('status', 'active')->first() : null;
    }

    /** §13/§16: token salah atau sudah dicabut → 401 dan tercatat di audit. */
    private function authed(Request $request): Outlet
    {
        $outlet = $this->outlet($request);
        if (! $outlet) {
            \App\Core\Sync\SyncGateway::audit(null, 'sync_auth_failed', 'outlets', (string) ($request->header('X-Outlet-Id') ?? '-'), ['path' => $request->path()]);
            abort(response()->json(['message' => self::MSG_TOKEN], 401));
        }

        return $outlet;
    }

    private function stats(Request $request): array
    {
        return (array) $request->input('stats', []) + ['app_version' => $request->header('X-App-Version'), 'transport' => $request->header('X-Sync-Transport', 'periodic')];
    }

    public function ping(Request $request)
    {
        $outlet = $this->authed($request);
        \App\Core\Sync\SyncGateway::recordState($outlet, array_filter(['app_version' => $request->header('X-App-Version'), 'transport' => $request->header('X-Sync-Transport')]));

        return response()->json(['ok' => true, 'time' => now()->toIso8601String()]);
    }

    /** §7.4: outlet menarik perubahan sejak cursor, per halaman sampai habis. Outlet juga meng-ack cursor terakhir. */
    public function pull(Request $request)
    {
        $outlet = $this->authed($request);
        \App\Core\Sync\ChangeLog::capture();
        $cursor = (int) $request->query('cursor', 0);
        $page = \App\Core\Sync\ChangeLog::page($outlet->id, $cursor);
        \App\Core\Sync\SyncGateway::state($outlet);
        DB::table('outlet_sync_state')->where('outlet_id', $outlet->id)->update(['cursor' => $cursor, 'updated_at' => now()]);
        $outlet->update(['last_seen_at' => now()]);

        return response()->json(['time' => now()->toIso8601String()] + $page);
    }

    /** §6.3: menerima batch outbox lokal; setiap data dibalas ack. Idempotent: (outlet, entity, id, version) unik. */
    public function push(Request $request)
    {
        $outlet = $this->authed($request);
        $records = $request->validate([
            'records' => 'present|array|max:'.max(200, (int) config('sync.batch_records')),
            'records.*.entity' => 'required|string',
            'records.*.entity_id' => 'required|string',
            'records.*.version' => 'required|integer',
            'records.*.seq' => 'nullable|integer',
            'records.*.payload' => 'required|array',
        ])['records'];
        $stats = $this->stats($request);
        if ($request->has('outbox_pending') && ! isset($stats['pending'])) {
            $stats['pending'] = (int) $request->input('outbox_pending');
        }
        $res = \App\Core\Sync\SyncGateway::receive($outlet, $records, $stats);
        $accepted = array_values(array_map(fn ($a) => ['entity' => $a['entity'], 'entity_id' => $a['entity_id'], 'version' => $a['version']],
            array_filter($res['acks'], fn ($a) => in_array($a['status'], ['applied', 'rejected'], true))));

        return response()->json(['acks' => $res['acks'], 'accepted' => $accepted, 'missing_seq' => $res['missing_seq']]);
    }

    /** §13: otorisasi channel privat Reverb `private-outlet.{id}` memakai token server. Channel outlet lain ditolak. */
    public function wsAuth(Request $request)
    {
        $outlet = $this->authed($request);
        $data = $request->validate(['socket_id' => 'required|string', 'channel_name' => 'required|string']);
        if ($data['channel_name'] !== 'private-outlet.'.$outlet->id) {
            \App\Core\Sync\SyncGateway::audit($outlet, 'sync_channel_denied', 'outlets', $outlet->id, ['channel' => $data['channel_name']]);
            abort(403, 'Channel outlet lain ditolak.');
        }
        $app = config('reverb.apps.apps.0');

        return response()->json(['auth' => $app['key'].':'.hash_hmac('sha256', $data['socket_id'].':'.$data['channel_name'], (string) $app['secret'])]);
    }

    /** §10: potongan lampiran (256 KB, checksum). Balasan berisi bagian yang masih hilang. */
    public function chunk(Request $request)
    {
        $outlet = $this->authed($request);
        $d = $request->validate(['file_id' => 'required|string|max:64', 'name' => 'required|string|max:200', 'mime' => 'nullable|string|max:100',
            'size' => 'required|integer|min:1', 'checksum' => 'required|string|size:64', 'total' => 'required|integer|min:1',
            'chunk_no' => 'required|integer|min:0', 'chunk_checksum' => 'required|string|size:64', 'data' => 'required|string']);

        return response()->json(\App\Core\Sync\FileChunks::receive($outlet, $d));
    }

    /** §10: status lampiran: bagian yang belum diterima (cloud hanya meminta bagian itu). */
    public function fileStatus(Request $request)
    {
        $this->authed($request);

        return response()->json(\App\Core\Sync\FileChunks::status((string) $request->query('file_id')));
    }

    /** §15 PT-8: pemulihan — outlet menarik kembali data transaksinya sendiri dari cloud, per halaman. */
    public function recover(Request $request)
    {
        $outlet = $this->authed($request);
        $table = (string) $request->query('table');
        abort_unless(\App\Core\Sync\UpApplier::allowed($table) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'outlet_id'), 422, 'Tabel tidak bisa dipulihkan.');
        $rows = DB::table($table)->where('outlet_id', $outlet->id)->where('id', '>', (string) $request->query('after', ''))->orderBy('id')->limit(500)->get();

        return response()->json(['table' => $table, 'rows' => $rows->map(fn ($r) => (array) $r)->all(), 'more' => $rows->count() === 500]);
    }

    /** §9: calon pasien ganda untuk Pendaftaran outlet asal (dipanggil server lokal). */
    public function duplicates(Request $request)
    {
        $outlet = $this->authed($request);

        return response()->json(['rows' => \App\Core\Sync\PatientMatcher::pending($outlet->id)->map(fn ($r) => (array) $r)->all()]);
    }

    public function decideDuplicate(Request $request, string $id)
    {
        $outlet = $this->authed($request);
        $d = $request->validate(['action' => 'required|in:merge,reject,undo', 'user_sync_uuid' => 'nullable|string']);
        abort_unless(DB::table('patient_duplicates')->where('id', $id)->where('outlet_id', $outlet->id)->exists(), 404);
        $userId = (int) (DB::table('users')->where('sync_uuid', $d['user_sync_uuid'] ?? '')->value('id') ?? 0);
        match ($d['action']) {
            'merge' => \App\Core\Sync\PatientMatcher::merge($id, $userId ?: null),
            'reject' => \App\Core\Sync\PatientMatcher::reject($id, $userId),
            'undo' => \App\Core\Sync\PatientMatcher::undo($id, $userId),
        };

        return response()->json(['ok' => true]);
    }

    /**
     * Cari pasien lintas cabang lewat NIK. HANYA data induk + ringkasan kunjungan (tanpa isi klinis).
     * Isi rekam medis tidak pernah dikirim lintas cabang tanpa keputusan kebijakan/persetujuan pasien.
     */
    public function patientLookup(Request $request)
    {
        $this->authed($request);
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
