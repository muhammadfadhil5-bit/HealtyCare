<?php

namespace App\Modules\Procurement\Http;

use App\Core\Procurement\ProcurementService as S;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ProcurementController extends Controller
{
    private function names(): array
    {
        return ['items' => Entity::for('items')->newQuery()->pluck('name', 'id'), 'suppliers' => Entity::for('suppliers')->newQuery()->pluck('name', 'id'),
            'users' => DB::table('users')->pluck('name', 'id')];
    }

    /** Halaman depan Purchasing: kartu menu (§7). */
    public function home()
    {
        $today = today()->toDateString();
        $cards = [
            ['Permintaan Pembelian', DB::table('purchase_requests')->where('status', 'diajukan')->count().' PR menunggu diproses', route('procurement.pr.index')],
            ['PO', DB::table('e_purchase_orders')->whereIn('status', ['pending_finance', 'pending_owner'])->count().' menunggu persetujuan · '.DB::table('e_purchase_orders')->where('status', 'ordered')->count().' dipesan', route('procurement.po.index')],
            ['Saran Pengadaan', DB::table('e_purchase_orders')->where('status', 'draft')->where('source', 'suggestion')->count().' draf PO dari saran', route('procurement.suggest')],
            ['Retur ke Supplier', DB::table('supplier_returns')->where('status', '!=', 'dikonfirmasi')->count().' retur belum dikonfirmasi', route('procurement.returns')],
            ['Supplier', DB::table('e_suppliers')->where('is_active', true)->count().' supplier aktif', route('entity.index', 'suppliers')],
            ['Kontrak & Harga', DB::table('e_supplier_prices')->whereBetween('valid_to', [$today, today()->addDays(30)->toDateString()])->count().' kontrak habis dalam 30 hari', route('entity.index', 'supplier_prices')],
            ['Evaluasi Supplier', 'Skor otomatis dari ketepatan, penolakan, retur, harga', route('procurement.evaluation')],
            ['Perencanaan kebutuhan', DB::table('e_supply_plans')->count().' rencana (diisi manual)', route('entity.index', 'supply_plans')],
        ];

        return view('procurement::home', ['cards' => $cards]);
    }

    public function orders(Request $request)
    {
        $status = $request->query('status');
        $pos = Entity::for('purchase_orders')->newQuery()->when($status, fn ($q) => $q->where('status', $status))->orderByDesc('created_at')->limit(200)->get();

        return view('procurement::orders', ['pos' => $pos, 'status' => $status] + $this->names());
    }

    public function create(Request $request)
    {
        $ids = (array) $request->query('pr', []);

        return view('procurement::create', ['prs' => DB::table('purchase_requests')->whereIn('id', $ids)->where('status', 'diajukan')->get()] + $this->names());
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);
        $d = $request->validate(['supplier_id' => 'required|string', 'notes' => 'nullable|string|max:300', 'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'nullable|string', 'lines.*.description' => 'nullable|string|max:200', 'lines.*.qty' => 'nullable|numeric|min:0', 'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.request_id' => 'nullable|string']);
        $lines = collect($d['lines'])->filter(fn ($l) => (float) ($l['qty'] ?? 0) > 0 && (! empty($l['item_id']) || ! empty($l['description'])))->values()->all();
        if (! $lines) {
            return back()->withErrors(['lines' => 'Isi minimal satu barang.'])->withInput();
        }
        $po = S::createPo($d['supplier_id'], $lines, $request->user(), collect($lines)->pluck('request_id')->filter()->isNotEmpty() ? 'pr' : 'manual', $d['notes'] ?? null);

        return redirect()->route('procurement.po.show', $po->id)->with('status', "Draf {$po->po_no} dibuat.");
    }

    public function show(string $id)
    {
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);

        return view('procurement::show', ['po' => $po, 'lines' => Entity::for('po_items')->newQuery()->where('po_id', $id)->get(),
            'requests' => DB::table('purchase_requests')->where('po_id', $id)->get(), 'payable' => DB::table('payables')->where('po_id', $id)->first(),
            'limit' => S::limit(), 'supplier' => Entity::for('suppliers')->newQuery()->find($po->supplier_id)] + $this->names());
    }

    public function print(string $id)
    {
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);
        abort_unless(in_array($po->status, ['ordered', 'received', 'approved'], true), 403, 'PO belum disetujui dan tidak dapat dikirim ke supplier.');

        return view('procurement::print', ['po' => $po, 'lines' => Entity::for('po_items')->newQuery()->where('po_id', $id)->get(),
            'supplier' => Entity::for('suppliers')->newQuery()->find($po->supplier_id)] + $this->names());
    }

    public function updateLine(Request $request, string $id, string $line)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);
        $d = $request->validate(['qty' => 'required|numeric|gt:0', 'unit_price' => 'required|numeric|min:0']);
        S::updateLine(Entity::for('purchase_orders')->newQuery()->findOrFail($id), $line, $d, $request->user());

        return back()->with('status', 'Baris PO diperbarui.');
    }

    public function submit(Request $request, string $id)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);

        return back()->with('status', S::submit(Entity::for('purchase_orders')->newQuery()->findOrFail($id), $request->user()));
    }

    public function decide(Request $request, string $id)
    {
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:300']);
        S::decide(Entity::for('purchase_orders')->newQuery()->findOrFail($id), $request->user(), $d['decision'] === 'approve', $d['reason'] ?? null);

        return back()->with('status', $d['decision'] === 'approve' ? 'PO disetujui.' : 'PO dikembalikan ke Draf.');
    }

    public function send(Request $request, string $id)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);
        S::send($po);

        return redirect()->route('procurement.po.show', $id)->with('status', "PO {$po->po_no} dikirim ke supplier. Cetak atau simpan sebagai PDF.")->with('print', true);
    }

    public function cancel(Request $request, string $id)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);
        S::cancel(Entity::for('purchase_orders')->newQuery()->findOrFail($id), (string) $request->validate(['reason' => 'required|string|max:200'])['reason']);

        return back()->with('status', 'PO dibatalkan.');
    }

    // ---------- PR ----------

    public function requests()
    {
        return view('procurement::requests', ['rows' => DB::table('purchase_requests')->orderByRaw("case when status = 'diajukan' then 0 else 1 end")->orderByDesc('created_at')->limit(200)->get(),
            'poNos' => DB::table('e_purchase_orders')->pluck('po_no', 'id'), 'poStatus' => DB::table('e_purchase_orders')->pluck('status', 'id'), 'mine' => false] + $this->names());
    }

    public function rejectRequest(Request $request, string $id)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);
        $r = $request->validate(['reason' => 'required|string|max:300'])['reason'];
        DB::table('purchase_requests')->where('id', $id)->where('status', 'diajukan')->update(['status' => 'ditolak', 'reject_reason' => $r, 'updated_at' => now()]);

        return back()->with('status', 'Permintaan ditolak.');
    }

    public function myRequests(Request $request)
    {
        return view('procurement::requests', ['rows' => DB::table('purchase_requests')->where('requested_by', $request->user()->id)->orderByDesc('created_at')->limit(100)->get(),
            'poNos' => DB::table('e_purchase_orders')->pluck('po_no', 'id'), 'poStatus' => DB::table('e_purchase_orders')->pluck('status', 'id'), 'mine' => true] + $this->names());
    }

    public function storeRequest(Request $request)
    {
        $d = $request->validate(['item_id' => 'nullable|string', 'description' => 'nullable|required_without:item_id|string|max:200', 'qty' => 'required|numeric|gt:0',
            'reason' => 'nullable|string|max:300', 'needed_by' => 'nullable|date']);
        S::request($d, $request->user(), $request->user()->role === 'ga' ? 'ga' : 'warehouse');

        return back()->with('status', 'Permintaan pembelian dikirim ke Purchasing.');
    }

    // ---------- Saran, retur, evaluasi ----------

    public function suggestions()
    {
        return view('procurement::suggestions', ['rows' => S::suggestions(), 'drafts' => Entity::for('purchase_orders')->newQuery()->where('status', 'draft')->where('source', 'suggestion')->latest()->get(),
            'stale' => S::staleOutlets()] + $this->names());
    }

    public function runSuggestions(Request $request)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);

        return back()->with('status', S::runSuggestions($request->user()).' draf PO dibuat dari saran.');
    }

    public function returns()
    {
        return view('procurement::returns', ['rows' => DB::table('supplier_returns')->orderByDesc('created_at')->limit(200)->get(), 'poNos' => DB::table('e_purchase_orders')->pluck('po_no', 'id')] + $this->names());
    }

    public function advanceReturn(Request $request, string $id)
    {
        abort_unless($request->user()->can('procurement.manage'), 403);

        return back()->with('status', 'Retur: '.S::advanceReturn($id, $request->user()).'.');
    }

    public function evaluation(Request $request)
    {
        $from = (string) $request->query('dari', today()->subMonths(6)->toDateString());
        $to = (string) $request->query('sampai', today()->toDateString());

        return view('procurement::evaluation', ['rows' => S::evaluation($from, $to), 'from' => $from, 'to' => $to, 'min' => S::MIN_SCORE]);
    }
}
