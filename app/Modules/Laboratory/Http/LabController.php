<?php

namespace App\Modules\Laboratory\Http;

use App\Core\Lab\SupportOrders;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Queue\StageQueue;
use App\Models\LabOrder;
use App\Models\LabTest;
use App\Models\QueueEntry;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** K13 Laboratorium (Spec Laboratorium dan Radiologi 5.1, 5.2, 6.1). */
class LabController extends Controller
{
    private const ACTIVE = ['awaiting_payment', 'awaiting_sample', 'sampled', 'resulted'];

    /** Antrian Lab: order aktif + yang divalidasi hari ini. Urut waktu siap dikerjakan, paling lama di atas. */
    public function index(Request $request)
    {
        $done = $request->query('f') === 'selesai';
        $orders = LabOrder::with('visit.patient')->where('outlet_id', CurrentOutlet::id())
            ->when($done, fn ($q) => $q->where('status', 'validated')->whereDate('validated_at', today()),
                fn ($q) => $q->whereIn('status', self::ACTIVE))
            ->get()->groupBy('visit_id');
        $entries = QueueEntry::where('stage', 'lab')->whereIn('visit_id', $orders->keys())->whereIn('status', QueueEntry::ACTIVE)->get()->keyBy('visit_id');
        $rows = $orders->map(fn ($os) => ['visit' => $os->first()->visit, 'orders' => $os, 'entry' => $entries[$os->first()->visit_id] ?? null])
            ->sortBy(fn ($r) => [$r['orders']->contains('status', 'awaiting_payment') ? 1 : 0, $r['orders']->min('ready_at') ?? $r['orders']->min('created_at')])->values();

        return view('laboratory::index', ['rows' => $rows, 'done' => $done]);
    }

    public function callNext(Request $request)
    {
        $entry = StageQueue::callNext('lab', SupportOrders::ROOM['lab'], $request->user()->id);

        return back()->with('status', $entry ? "Memanggil {$entry->queue_code} ke Laboratorium." : 'Tidak ada pasien menunggu di Antrian Lab.');
    }

    public function call(Request $request, QueueEntry $entry)
    {
        $this->entry($entry);
        StageQueue::call($entry, SupportOrders::ROOM['lab'], $request->user()->id);

        return back()->with('status', "Memanggil {$entry->queue_code} ke Laboratorium.");
    }

    public function recall(Request $request, QueueEntry $entry)
    {
        $this->entry($entry);
        StageQueue::recall($entry, $request->user()->id);

        return back()->with('status', "Panggilan {$entry->queue_code} diulang.");
    }

    public function skip(QueueEntry $entry)
    {
        $this->entry($entry);
        StageQueue::skip($entry);

        return back()->with('status', "{$entry->queue_code} dilewati dan dipindah ke paling bawah Antrian Lab.");
    }

    public function show(Visit $visit)
    {
        $orders = $this->orders($visit);
        self::audit($visit, 'lab_opened');

        return view('laboratory::show', [
            'visit' => $visit->load('patient', 'consultation'), 'orders' => $orders,
            'tests' => LabTest::whereIn('id', $orders->pluck('test_id'))->get()->keyBy('id'),
        ]);
    }

    /** L4 Ambil Sampel: wajib lunas/ditanggung dan konfirmasi identitas. */
    public function sample(Request $request, Visit $visit)
    {
        $orders = $this->orders($visit);
        $this->notUnpaid($orders);
        if (! $request->boolean('identity_confirmed')) {
            throw ValidationException::withMessages(['identity_confirmed' => 'Konfirmasi nama dan tanggal lahir pasien sebelum melanjutkan.']);
        }
        $todo = $orders->where('status', 'awaiting_sample');
        abort_if($todo->isEmpty(), 409, 'Tidak ada pemeriksaan yang menunggu sampel.');
        $code = SupportOrders::sampleCode();
        DB::transaction(function () use ($todo, $code, $request, $visit) {
            $todo->each(fn ($o) => $o->update(['status' => 'sampled', 'sample_code' => $code, 'sampled_at' => now(),
                'sampled_by' => $request->user()->id, 'sampled_by_name' => $request->user()->name]));
            SupportOrders::leaveQueue($visit, 'lab');
        });

        return redirect()->route('lab.show', $visit)->with('status', "Sampel diambil ($code). Label siap dicetak.")->with('print_label', true);
    }

    /** L5 Tolak Sampel: wajib alasan, kembali Menunggu sampel dan masuk antrian lagi. */
    public function reject(Request $request, Visit $visit)
    {
        $reason = trim((string) $request->input('reason'));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Isi alasan sampel ditolak.']);
        }
        $orders = $this->orders($visit)->where('status', 'sampled');
        abort_if($orders->isEmpty(), 409, 'Hanya sampel yang sudah diambil dan belum ada hasil yang bisa ditolak.');
        DB::transaction(function () use ($orders, $reason, $request, $visit) {
            $orders->each(fn ($o) => $o->update(['status' => 'awaiting_sample', 'ready_at' => now(),
                'rejections' => array_merge($o->rejections ?? [], [['at' => now()->toIso8601String(), 'by' => $request->user()->name, 'reason' => $reason, 'sample_code' => $o->sample_code]]),
                'sample_code' => null, 'sampled_at' => null]));
            SupportOrders::markReady($visit);
        });

        return back()->with('status', 'Sampel ditolak. Pasien kembali ke Antrian Lab untuk pengambilan ulang.');
    }

    /** L7 Simpan Hasil (diketik). Nilai kosong boleh disimpan sebagian; Validasi yang mewajibkan semua terisi. */
    public function results(Request $request, Visit $visit)
    {
        $orders = $this->orders($visit)->keyBy('id');
        $tests = LabTest::whereIn('id', $orders->pluck('test_id'))->get()->keyBy('id');
        $values = (array) $request->input('values', []);
        $errors = [];
        foreach ($values as $id => $raw) {
            $o = $orders[$id] ?? null;
            $t = $o ? ($tests[$o->test_id] ?? null) : null;
            if ($o && $t?->isPanel() && in_array($o->status, ['sampled', 'resulted'], true)) {
                foreach ($t->components as $c) {
                    $v = trim((string) (((array) $raw)[$c['code']] ?? ''));
                    if ($v !== '' && ! is_numeric(str_replace(',', '.', $v))) {
                        $errors["values.$id.{$c['code']}"] = "Hasil {$c['name']} harus berupa angka, mis. 12,5.";
                    }
                }
                continue;
            }
            $raw = trim((string) (is_array($raw) ? '' : $raw));
            if (! $o || $raw === '' || ! in_array($o->status, ['sampled', 'resulted'], true)) {
                continue;
            }
            if ($t?->numeric && ! is_numeric(str_replace(',', '.', $raw))) {
                $errors["values.$id"] = "Hasil {$o->test_name} harus berupa angka, mis. 182 atau 4,5.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        foreach ($values as $id => $raw) {
            $o = $orders[$id] ?? null;
            $t = $o ? ($tests[$o->test_id] ?? null) : null;
            if ($o && $t?->isPanel()) {
                if (in_array($o->status, ['sampled', 'resulted'], true) && collect((array) $raw)->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty()) {
                    self::storePanel($o, $t, (array) $raw, 'diketik');
                }
                continue;
            }
            $raw = trim((string) (is_array($raw) ? '' : $raw));
            if (! $o || $raw === '' || ! in_array($o->status, ['sampled', 'resulted'], true) || $raw === (string) $o->result_value) {
                continue;
            }
            self::storeResult($o, $tests[$o->test_id] ?? null, $raw, 'diketik');
        }
        if ($request->filled('notes')) {
            $orders->whereIn('status', ['sampled', 'resulted'])->each(fn ($o) => $o->update(['result_notes' => $request->input('notes')]));
        }

        return back()->with('status', 'Hasil tersimpan.');
    }

    /** L6 Hasil dari alat: {sample_code, test_code, value}. Sampel yang belum diambil ditolak dan dicatat. */
    public function device(Request $request)
    {
        $d = $request->validate(['sample_code' => 'required|string', 'test_code' => 'required|string', 'value' => 'required|string|max:50']);
        $test = LabTest::where('code', $d['test_code'])->first();
        $o = $test ? LabOrder::where('sample_code', $d['sample_code'])->where('test_id', $test->id)->where('outlet_id', CurrentOutlet::id())->first() : null;
        $component = null;
        if (! $test) {
            // Alat mengirim kode parameter panel, mis. "HB" untuk Darah Lengkap.
            foreach (LabOrder::where('sample_code', $d['sample_code'])->where('outlet_id', CurrentOutlet::id())->get() as $cand) {
                $ct = LabTest::find($cand->test_id);
                if ($ct?->isPanel() && collect($ct->components)->contains('code', $d['test_code'])) {
                    [$o, $test, $component] = [$cand, $ct, $d['test_code']];
                    break;
                }
            }
        }
        if (! $o || ! in_array($o->status, ['sampled', 'resulted'], true)) {
            DB::table('audit_logs')->insert(['sync_uuid' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $request->user()?->id, 'outlet_id' => CurrentOutlet::id(),
                'entity' => 'lab_device', 'entity_id' => $d['sample_code'], 'action' => 'device_result_rejected', 'changes' => json_encode($d), 'created_at' => now()]);

            return response()->json(['message' => 'Tidak ada sampel yang cocok atau sampel belum diambil.'], 422);
        }
        $component ? self::storePanel($o, $test, [$component => $d['value']], 'alat') : self::storeResult($o, $test, $d['value'], 'alat');

        return response()->json(['status' => $o->fresh()->status, 'flag' => $o->fresh()->result_flag]);
    }

    /** L8 Validasi: semua pemeriksaan harus punya nilai. Hasil lalu tampil di RME. */
    public function validateResults(Request $request, Visit $visit)
    {
        $orders = $this->orders($visit)->whereIn('status', ['sampled', 'resulted']);
        abort_if($orders->isEmpty(), 409, 'Tidak ada hasil yang menunggu validasi.');
        $missing = [];
        foreach ($orders as $o) {
            if ($o->status !== 'resulted' || blank($o->result_value)) {
                $missing["values.{$o->id}"] = "Isi hasil {$o->test_name} sebelum validasi.";
            } elseif ($o->result_components && ($empty = collect($o->result_components)->whereNull('value'))->isNotEmpty()) {
                $missing["values.{$o->id}"] = "Isi semua parameter {$o->test_name} sebelum validasi: ".$empty->pluck('name')->join(', ').'.';
            }
        }
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }
        $me = $request->user();
        $own = $orders->filter(fn ($o) => (int) $o->result_by === (int) $me->id);
        if ($own->isNotEmpty() && self::hasOtherAnalyst($me->id)) {
            throw ValidationException::withMessages(['validate' => 'Hasil '.$own->pluck('test_name')->join(', ').' Anda isi sendiri. Validasi harus oleh analis lain.']);
        }
        $orders->each(fn ($o) => $o->update(['status' => 'validated', 'validated_at' => now(), 'validated_by' => $me->id, 'validated_by_name' => $me->name,
            'self_validated' => (int) $o->result_by === (int) $me->id]));

        return back()->with('status', $own->isNotEmpty() ? 'Hasil divalidasi dan masuk RME. Tercatat divalidasi sendiri karena tidak ada analis lain.' : 'Hasil divalidasi dan masuk RME.');
    }

    /** L10 Koreksi Hasil: wajib alasan, versi lama tetap tersimpan. */
    public function correct(Request $request, LabOrder $order)
    {
        abort_unless($order->outlet_id === CurrentOutlet::id(), 404);
        abort_unless($order->status === 'validated', 409, 'Hanya hasil yang sudah divalidasi yang dikoreksi lewat Koreksi Hasil.');
        $value = trim((string) $request->input('value'));
        $reason = trim((string) $request->input('reason'));
        $errors = [];
        $test = LabTest::find($order->test_id);
        $panel = null;
        if ($test?->isPanel()) {
            // Koreksi panel: hanya parameter yang diisi yang diganti, sisanya tetap.
            $in = array_filter(array_map(fn ($v) => trim((string) $v), (array) $request->input('components', [])), fn ($v) => $v !== '');
            foreach ($in as $code => $v) {
                if (! is_numeric(str_replace(',', '.', $v))) {
                    $errors["components.$code"] = 'Nilai '.(collect($test->components)->firstWhere('code', $code)['name'] ?? $code).' harus berupa angka.';
                }
            }
            if (! $in) {
                $errors['value'] = "Isi minimal satu parameter {$order->test_name} yang dikoreksi.";
            }
            $panel = SupportOrders::panelResult($test, array_merge(collect($order->result_components ?? [])->pluck('value', 'code')->all(), $in));
            $value = (string) $panel[1];
        }
        if ($value === '' && ! $panel) {
            $errors['value'] = "Isi hasil {$order->test_name}.";
        }
        if ($reason === '') {
            $errors['reason'] = 'Isi alasan koreksi.';
        }
        if (! $panel && $value !== '' && $test?->numeric && ! is_numeric(str_replace(',', '.', $value))) {
            $errors['value'] = "Hasil {$order->test_name} harus berupa angka, mis. 182 atau 4,5.";
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $order->update([
            'versions' => array_merge($order->versions ?? [], [['value' => $order->result_value, 'flag' => $order->result_flag, 'source' => $order->result_source,
                'validated_at' => $order->validated_at?->toIso8601String(), 'validated_by' => $order->validated_by_name,
                'replaced_at' => now()->toIso8601String(), 'replaced_by' => $request->user()->name, 'reason' => $reason, 'components' => $order->result_components]]),
            'result_value' => $value, 'result_flag' => $panel ? $panel[2] : SupportOrders::flag($test, $value), 'result_components' => $panel ? $panel[0] : $order->result_components, 'result_source' => 'diketik', 'result_at' => now(),
            'corrected' => true, 'validated_at' => now(), 'validated_by' => $request->user()->id, 'validated_by_name' => $request->user()->name,
        ]);

        return back()->with('status', "Hasil {$order->test_name} dikoreksi. Versi lama tetap tersimpan.");
    }

    /** L12 Batalkan Order (PT-4: sementara oleh analis): hanya sebelum sampel diambil, wajib alasan, tidak terhapus. */
    public function cancel(Request $request, Visit $visit)
    {
        $reason = trim((string) $request->input('reason'));
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'Isi alasan pembatalan.']);
        }
        $orders = $this->orders($visit);
        abort_if($orders->whereNotIn('status', ['awaiting_payment', 'awaiting_sample'])->isNotEmpty(), 409, 'Order yang sampelnya sudah diambil tidak bisa dibatalkan.');
        DB::transaction(function () use ($orders, $reason, $visit) {
            $invoice = \App\Models\Invoice::where('visit_id', $visit->id)->first();
            foreach ($orders as $o) {
                $o->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
                $price = (float) (LabTest::find($o->test_id)?->price ?? 0);
                if ($invoice && $invoice->status === 'open' && $price > 0) {
                    \App\Core\Billing\BillingService::addItem($invoice, null, "Batal Lab: {$o->test_name}", 1, -$price, 'tindakan', LabTest::find($o->test_id)?->code);
                }
            }
            QueueEntry::where('visit_id', $visit->id)->where('stage', 'lab')->whereIn('status', QueueEntry::ACTIVE)->update(['status' => 'cancelled', 'updated_at' => now()]);
        });

        return redirect()->route('lab.index')->with('status', "Order lab {$visit->queue_code} dibatalkan.");
    }

    public function label(Visit $visit)
    {
        $orders = $this->orders($visit)->whereNotNull('sample_code');
        abort_if($orders->isEmpty(), 409, 'Sampel belum diambil.');

        return view('laboratory::label', ['visit' => $visit->load('patient'), 'orders' => $orders]);
    }

    /** L9 Cetak Hasil: hanya hasil yang sudah divalidasi. */
    public function print(Visit $visit)
    {
        $orders = $this->orders($visit)->where('status', 'validated');
        abort_if($orders->isEmpty(), 409, 'Belum ada hasil yang divalidasi.');

        return view('laboratory::print', ['visit' => $visit->load('patient'), 'orders' => $orders, 'outlet' => CurrentOutlet::get()]);
    }

    /** Simpan hasil panel; nilai parameter yang tidak dikirim tetap memakai nilai sebelumnya. */
    public static function storePanel(LabOrder $o, LabTest $t, array $values, string $source): void
    {
        $prev = collect($o->result_components ?? [])->pluck('value', 'code')->all();
        [$rows, $summary, $flag] = SupportOrders::panelResult($t, array_merge($prev, array_filter(array_map(fn ($v) => trim((string) $v), $values), fn ($v) => $v !== '')));
        $o->update(['result_components' => $rows, 'result_value' => $summary, 'result_source' => $source] + self::entrant($source) + [ 'result_flag' => $flag, 'result_at' => now(), 'status' => 'resulted']);
    }

    /** Pengisi hasil: analis yang mengetik; hasil dari alat tidak punya pengisi (boleh divalidasi analis mana pun). */
    private static function entrant(string $source): array
    {
        $u = $source === 'diketik' ? auth()->user() : null;

        return ['result_by' => $u?->id, 'result_by_name' => $u?->name];
    }

    /** Ada analis lab aktif lain di outlet ini selain $userId? Kalau tidak, validasi sendiri diizinkan dan ditandai. */
    public static function hasOtherAnalyst(int $userId): bool
    {
        return \App\Models\User::where('role', 'lab_analyst')->where('id', '!=', $userId)->where('outlet_id', CurrentOutlet::id())
            ->where(fn ($q) => $q->whereNull('is_active')->orWhere('is_active', true))->exists();
    }

    public static function storeResult(LabOrder $o, ?LabTest $t, string $value, string $source): void
    {
        $o->update(self::entrant($source) + ['result_value' => $value, 'result_source' => $source, 'result_flag' => SupportOrders::flag($t, $value), 'result_at' => now(), 'status' => 'resulted']);
    }

    private function orders(Visit $visit)
    {
        abort_unless($visit->outlet_id === CurrentOutlet::id(), 404);
        $orders = LabOrder::where('visit_id', $visit->id)->where('status', '!=', 'cancelled')->orderBy('test_name')->get();
        abort_if($orders->isEmpty(), 404, 'Tidak ada order lab untuk kunjungan ini.');

        return $orders;
    }

    /** LR03: pasien yang belum membayar tidak bisa diambil sampelnya (dicek di server). */
    private function notUnpaid($orders): void
    {
        if ($orders->contains('status', 'awaiting_payment')) {
            throw ValidationException::withMessages(['payment' => 'Order belum dibayar. Arahkan pasien ke kasir dulu.']);
        }
    }

    private function entry(QueueEntry $entry): void
    {
        abort_unless($entry->outlet_id === CurrentOutlet::id() && $entry->stage === 'lab', 404);
    }

    public static function audit(Visit $visit, string $action): void
    {
        DB::table('audit_logs')->insert(['sync_uuid' => (string) \Illuminate\Support\Str::uuid(), 'actor_sync_uuid' => auth()->user()?->sync_uuid, 'user_id' => auth()->id(),
            'outlet_id' => $visit->outlet_id, 'entity' => 'visits', 'entity_id' => (string) $visit->id, 'action' => $action,
            'changes' => json_encode(['queue_code' => $visit->queue_code]), 'created_at' => now()]);
    }
}
