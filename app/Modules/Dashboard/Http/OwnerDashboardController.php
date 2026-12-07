<?php

namespace App\Modules\Dashboard\Http;

use App\Core\Reporting\OwnerDashboard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Spec Dashboard Owner (C36). Bagian keuangan tidak dihitung/dikirim untuk role tanpa dashboard.owner.finance. */
class OwnerDashboardController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('dashboard.owner.view'), 403);

        return view('dashboard::owner', $this->data($request));
    }

    /** Endpoint data keuangan (laba, kas & piutang, fee): hanya Owner/Finance. */
    public function finance(Request $request)
    {
        abort_unless($request->user()->can('dashboard.owner.finance'), 403);
        $d = $this->data($request);
        abort_if(isset($d['error']), 422, $d['error'] ?? '');

        return response()->json(collect($d['c'])->only(['profit', 'collected', 'unpaid'])->all() + ['fees' => $d['fees']]);
    }

    public function export(Request $request, string $format)
    {
        abort_unless($request->user()->can('dashboard.owner.view'), 403);
        if ($request->query('bagian') === 'keuangan') {
            abort_unless($request->user()->can('dashboard.owner.finance'), 403);
        }
        $d = $this->data($request);
        abort_if(isset($d['error']), 422, $d['error'] ?? '');
        if ($format === 'pdf') {
            return view('dashboard::owner-print', $d);
        }
        abort_unless($format === 'excel', 404);
        $xml = view('dashboard::owner-excel', $d)->render();

        return response($xml, 200, ['Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="dashboard-owner-'.$d['from']->format('Ymd').'-'.$d['to']->format('Ymd').'.xls"']);
    }

    private function data(Request $request): array
    {
        $user = $request->user();
        $finance = $user->can('dashboard.owner.finance');
        $periode = in_array($request->query('periode'), ['hari', 'minggu', 'bulan', 'bebas'], true) ? $request->query('periode') : 'bulan';
        $outletId = $request->query('outlet') ?: null;
        $allOutlets = DB::table('outlets')->orderBy('name')->get(['id', 'name', 'classification']);
        if ($outletId && ! $allOutlets->contains('id', $outletId)) {
            $outletId = null;
        }
        $base = ['periode' => $periode, 'outletId' => $outletId, 'allOutlets' => $allOutlets, 'finance' => $finance, 'q' => $request->only(['periode', 'outlet', 'dari', 'sampai'])];
        $p = OwnerDashboard::period(['periode' => $periode] + $request->only(['dari', 'sampai']));
        if (isset($p['error'])) {
            return $base + ['error' => $p['error']];
        }
        [$from, $to, $label] = $p;
        [$pFrom, $pTo] = OwnerDashboard::previous($from, $to, $periode);
        $s = new OwnerDashboard($from, $to, $outletId, $finance);
        $failed = [];
        $safe = function (string $part, callable $fn, $fallback = null) use (&$failed) {
            try {
                return $fn();
            } catch (\Throwable $e) {
                report($e);
                $failed[$part] = true;

                return $fallback;
            }
        };

        $now = $safe('c', fn () => $s->totals($from, $to), []);
        $prev = $safe('c', fn () => $s->totals($pFrom, $pTo), []);
        $c = [];
        foreach (['revenue', 'visits', 'avg'] + ($finance ? [3 => 'profit', 4 => 'collected'] : []) as $k) {
            $c[$k] = ['value' => $now[$k] ?? null, 'cmp' => OwnerDashboard::compare(isset($now[$k]) ? (float) $now[$k] : null, isset($prev[$k]) ? (float) $prev[$k] : null)];
        }
        $c['visits']['new'] = $now['visits_new'] ?? 0;
        $c['visits']['old'] = $now['visits_old'] ?? 0;
        if ($finance) {
            $c['unpaid'] = ['value' => $safe('c', fn () => $s->insurerUnpaid(), 0.0)];
        }

        $outlets = $s->outlets();
        $rev = $safe('d', fn () => $s->revenueByOutlet($from, $to), []);
        $revPrev = $safe('d', fn () => $s->revenueByOutlet($pFrom, $pTo), []);
        $vis = $safe('d', fn () => $s->visitsByOutlet($from, $to), []);
        $rows = $outlets->map(fn ($o) => [
            'id' => $o->id, 'name' => $o->name, 'apotek' => $o->classification === 'apotek',
            'revenue' => (float) ($rev[$o->id]['amount'] ?? 0),
            'count' => $o->classification === 'apotek' ? (int) ($rev[$o->id]['transactions'] ?? 0) : (int) ($vis[$o->id]['total'] ?? 0),
            'cmp' => OwnerDashboard::compare((float) ($rev[$o->id]['amount'] ?? 0), (float) ($revPrev[$o->id]['amount'] ?? 0)),
            'last' => OwnerDashboard::lastData($o->last_seen_at),
        ])->all();
        $clinicRevenue = collect($rows)->where('apotek', false)->sum('revenue');

        $showSs = $finance || config('erp.owner_dashboard.satusehat_for_marketing', true);

        return $base + [
            'from' => $from, 'to' => $to, 'label' => $label, 'pFrom' => $pFrom, 'pTo' => $pTo, 'failed' => $failed,
            'alerts' => $safe('b', fn () => $s->alerts($showSs), []),
            'c' => $c, 'rows' => $rows,
            'stale' => collect($rows)->where('last.stale', true)->pluck('name')->all(),
            'empty' => ($now['revenue'] ?? 0) == 0 && ($now['visits'] ?? 0) == 0,
            'payers' => $safe('e', fn () => $s->payers(), []),
            'services' => $safe('e', fn () => $s->topServices(), []),
            'drugs' => $safe('e', fn () => $s->topDrugs(), []),
            'fees' => $finance ? $safe('e', fn () => $s->fees($clinicRevenue), ['total' => 0, 'pct' => 0]) : null,
            'printedBy' => $user->name,
        ];
    }
}
