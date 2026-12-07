<?php

namespace App\Modules\CentralWarehouse\Http;

use App\Core\Inventory\StockService;
use App\Core\Inventory\WarehouseService as W;
use App\Models\Entity;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Spec Gudang Pusat §7: halaman kartu + satu halaman per menu. */
class WarehouseController extends Controller
{
    private function names(): array
    {
        return ['itemNames' => Entity::for('items')->newQuery()->orderBy('name')->pluck('name', 'id'), 'outletNames' => Outlet::orderBy('name')->pluck('name', 'id'),
            'outlets' => Outlet::where('status', 'active')->orderBy('name')->get(), 'frozen' => W::activeOpname()];
    }

    private function page(string $view, array $data = [])
    {
        return view("centralwarehouse::$view", $data + $this->names());
    }

    public function index()
    {
        $dist = Entity::for('distributions')->newQuery();
        $sent = (clone $dist)->where('status', 'sent')->get();
        $late = $sent->filter(fn ($d) => W::isLate($d))->count();
        $expiring = W::expiring();
        $lowCentral = Entity::for('items')->newQuery()->where('min_stock', '>', 0)->get()->filter(fn ($i) => StockService::balance(null, $i->id) < (float) $i->min_stock)->count();
        $lowOutlet = DB::table('e_stock_levels')->whereNotNull('outlet_id')->get()->filter(fn ($l) => StockService::balance($l->outlet_id, $l->item_id) < (float) $l->min_qty)->count();
        $quarantine = DB::table('stock_movements')->whereNull('outlet_id')->where('location', W::QUARANTINE)->sum('qty');
        $op = W::activeOpname();
        $u = auth()->user();

        $cards = [
            ['Stok Pusat', 'Nilai persediaan (HPP FEFO) Rp'.number_format(W::inventoryValue(), 0, ',', '.'), route('warehouse.stock'), null],
            ['Stok Gabungan', 'Stok semua outlet + terakhir sinkron', route('warehouse.combined'), null],
            ['Penerimaan PO', Entity::for('purchase_orders')->newQuery()->where('status', 'ordered')->count().' PO menunggu diterima', route('warehouse.receipts'), null],
            ['Permintaan Outlet', Entity::for('stock_requests')->newQuery()->whereIn('status', ['requested', 'partial'])->count().' menunggu / sisa', route('warehouse.requests'), null],
            ['Distribusi', $sent->count().' dalam perjalanan'.($late ? " · $late lewat 3 hari" : '').' · '.(clone $dist)->where('status', 'received_diff')->count().' selisih belum selesai', route('warehouse.distributions'), $late ? 'lewat' : null],
            ['Transfer', Entity::for('stock_transfers')->newQuery()->whereNotIn('status', ['done', 'rejected'])->count().' mutasi berjalan', route('warehouse.transfers'), null],
            ['Retur & Karantina', W::fmt((float) $quarantine).' unit di karantina', route('warehouse.returns'), null],
            ['Opname', $op ? ($op->status === 'pending' ? 'Menunggu persetujuan Finance' : 'Sedang dihitung (gudang beku)') : 'Tidak ada opname berjalan', route('warehouse.opname'), $op ? 'beku' : null],
            ['Pemusnahan', DB::table('disposals')->whereIn('status', ['pending', 'approved'])->count().' berjalan', route('warehouse.disposals'), null],
            ['Penyesuaian', DB::table('stock_adjustments')->where('status', 'pending')->count().' menunggu persetujuan', route('warehouse.adjustments'), null],
            ['Kedaluwarsa ≤ 90 hari', count($expiring).' batch · '.collect($expiring)->where('red', true)->count().' sisa < 30 hari', route('warehouse.stock'), collect($expiring)->where('red', true)->isNotEmpty() ? '< 30 hari' : null],
            ['Di bawah minimum', "Pusat $lowCentral · outlet $lowOutlet", $u->can('supply.minmax.manage') ? route('entity.index', 'stock_levels') : route('warehouse.stock'), null],
        ];
        if ($u->can('supply.minmax.manage')) {
            $cards[] = ['Min/Maks Outlet', 'Stok minimum, titik pesan ulang, maksimum', route('entity.index', 'stock_levels'), null];
        }
        if ($u->can('procurement.request') && \Illuminate\Support\Facades\Route::has('procurement.pr.mine')) {
            $cards[] = ['Permintaan Pembelian', 'Ajukan ke Purchasing', route('procurement.pr.mine'), null];
        }

        return $this->page('home', ['cards' => $cards]);
    }

    public function stock()
    {
        $items = Entity::for('items')->newQuery()->where('is_active', true)->orderBy('name')->get();

        return $this->page('stock', ['stock' => $items->map(fn ($i) => ['item' => $i, 'balance' => StockService::balance(null, $i->id), 'batches' => StockService::batches(null, $i->id)]), 'expiring' => W::expiring()]);
    }

    /** §10: stok gabungan semua outlet dengan waktu sinkron terakhir; > 24 jam ditandai. */
    public function combined()
    {
        $items = Entity::for('items')->newQuery()->where('is_active', true)->orderBy('name')->get();
        $outlets = Outlet::where('status', 'active')->orderBy('name')->get();

        return $this->page('combined', ['items' => $items, 'cols' => $outlets, 'stale' => now()->subHours(24)]);
    }

    public function receipts()
    {
        return $this->page('receipts', ['pos' => Entity::for('purchase_orders')->newQuery()->where('status', 'ordered')->orderBy('order_date')->get(), 'supplierNames' => Entity::for('suppliers')->newQuery()->pluck('name', 'id')]);
    }

    public function requests()
    {
        return $this->page('requests', ['requests' => Entity::for('stock_requests')->newQuery()->latest()->limit(100)->get()]);
    }

    public function distributions()
    {
        return $this->page('distributions', ['rows' => Entity::for('distributions')->newQuery()->latest()->limit(150)->get()->groupBy('dist_no')]);
    }

    public function transfers()
    {
        return $this->page('transfers', ['rows' => Entity::for('stock_transfers')->newQuery()->latest()->limit(100)->get()]);
    }

    public function returns()
    {
        $items = Entity::for('items')->newQuery()->orderBy('name')->get();

        return $this->page('returns', ['returns' => Entity::for('stock_returns')->newQuery()->whereIn('status', ['returned', 'quarantine'])->latest()->get(),
            'quarantine' => $items->map(fn ($i) => ['item' => $i, 'batches' => StockService::batches(null, $i->id, W::QUARANTINE)])->filter(fn ($r) => $r['batches'])]);
    }

    public function opname()
    {
        $op = W::activeOpname() ?? DB::table('warehouse_opnames')->latest()->first();

        return $this->page('opname', ['op' => $op, 'lines' => $op ? json_decode($op->lines, true) : [], 'diffs' => $op ? W::differences($op) : [], 'history' => DB::table('warehouse_opnames')->latest()->limit(10)->get()]);
    }

    public function disposals()
    {
        return $this->page('disposals', ['rows' => DB::table('disposals')->latest()->limit(100)->get()]);
    }

    public function adjustments()
    {
        return $this->page('adjustments', ['rows' => DB::table('stock_adjustments')->latest()->limit(100)->get()]);
    }

    /** Cetak dokumen mutasi / surat jalan. */
    public function print(string $no)
    {
        $rows = Entity::for('distributions')->newQuery()->where('dist_no', $no)->get();
        abort_if($rows->isEmpty(), 404);

        return $this->page('print', ['no' => $no, 'rows' => $rows, 'transfer' => Entity::for('stock_transfers')->newQuery()->where('transfer_no', $no)->first()]);
    }

    // ---------- Aksi ----------

    /** §4.3: distribusi tanpa permintaan → Disiapkan. */
    public function distribute(Request $request)
    {
        $d = $request->validate(['outlet_id' => 'required|exists:outlets,id', 'item_id' => 'required|string', 'qty' => 'required|numeric|gt:0', 'notes' => 'nullable|string|max:200']);
        [$no] = W::prepare($d['outlet_id'], $d['item_id'], (float) $d['qty'], $d['notes'] ?? null);

        return back()->with('status', "Distribusi $no disiapkan. Isi kurir dan resi untuk mengirim.");
    }

    public function fulfill(string $id)
    {
        return back()->with('status', W::approveRequest(Entity::for('stock_requests')->newQuery()->findOrFail($id)));
    }

    public function rejectRequest(Request $request, string $id)
    {
        $d = $request->validate(['reason' => 'required|string|max:200']);
        W::rejectRequest(Entity::for('stock_requests')->newQuery()->findOrFail($id), $d['reason']);

        return back()->with('status', 'Permintaan ditolak.');
    }

    public function ship(Request $request, string $no)
    {
        $d = $request->validate(['courier' => 'required|string|max:100', 'tracking_no' => 'required|string|max:100']);
        W::ship($no, $d['courier'], $d['tracking_no']);

        return back()->with('status', "Distribusi $no dalam perjalanan.");
    }

    public function cancel(string $no)
    {
        W::cancel($no);

        return back()->with('status', "Distribusi $no dibatalkan; stok kembali ke pusat.");
    }

    public function resolve(Request $request, string $id)
    {
        $d = $request->validate(['action' => 'required|in:resend,lost,miscount']);

        return back()->with('status', W::resolveDiff(Entity::for('distributions')->newQuery()->findOrFail($id), $d['action'], $request->user()));
    }

    public function storeTransfer(Request $request)
    {
        $d = $request->validate(['outlet_id' => 'required|exists:outlets,id', 'to_outlet_id' => 'required|exists:outlets,id', 'item_id' => 'required|string', 'qty' => 'required|numeric|gt:0', 'notes' => 'nullable|string|max:200']);
        $t = W::requestTransfer($d, $request->user());

        return back()->with('status', "Transfer {$t->transfer_no} diajukan.");
    }

    public function decideTransfer(Request $request, string $id)
    {
        W::approveTransfer(Entity::for('stock_transfers')->newQuery()->findOrFail($id), $request->user(), $request->input('decision') !== 'reject');

        return back()->with('status', 'Keputusan transfer disimpan.');
    }

    public function advanceTransfer(string $id)
    {
        return back()->with('status', W::advanceTransfer(Entity::for('stock_transfers')->newQuery()->findOrFail($id)));
    }

    public function po(string $id)
    {
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);
        $items = Entity::for('po_items')->newQuery()->where('po_id', $id)->get();

        return view('centralwarehouse::po', ['po' => $po, 'lines' => $items, 'itemNames' => Entity::for('items')->newQuery()->pluck('name', 'id'), 'supplier' => Entity::for('suppliers')->newQuery()->find($po->supplier_id)?->name, 'frozen' => W::activeOpname()]);
    }

    /** Spec Purchasing §4.3: jumlah dan harga harus sama dengan PO; ditolak saat opname. */
    public function receivePo(Request $request, string $id)
    {
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);
        $request->validate(['lines' => 'nullable|array', 'invoice_no' => 'nullable|string|max:60', 'lines.*.expiry' => 'nullable|date|after:today']);
        \App\Core\Procurement\ProcurementService::receive($po, (array) $request->input('lines', []), $request->input('invoice_no'), $request->user());

        return redirect()->route('warehouse.receipts')->with('status', "PO {$po->po_no} diterima; hutang tercatat di Keuangan.");
    }

    public function requestSupplierReturn(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'batch_no' => 'required|string', 'qty' => 'required|numeric|gt:0', 'reason' => 'required|string|max:300']);
        \App\Core\Procurement\ProcurementService::requestReturn($d, $request->user());

        return back()->with('status', 'Retur ke supplier diajukan ke Purchasing.');
    }

    /** §4.5: retur outlet masuk Karantina. */
    public function acceptReturn(string $id)
    {
        W::acceptReturn(Entity::for('stock_returns')->newQuery()->findOrFail($id));

        return back()->with('status', 'Retur diterima dan masuk Karantina.');
    }

    public function decideReturn(Request $request, string $id)
    {
        $d = $request->validate(['decision' => 'required|in:restock,supplier,disposal']);

        return back()->with('status', W::decideReturn(Entity::for('stock_returns')->newQuery()->findOrFail($id), $d['decision'], $request->user()));
    }

    public function startOpname(Request $request)
    {
        W::startOpname($request->user());

        return redirect()->route('warehouse.opname')->with('status', 'Opname dimulai. Gudang dibekukan.');
    }

    public function countOpname(Request $request, string $id)
    {
        $op = DB::table('warehouse_opnames')->where('id', $id)->first() ?? abort(404);
        W::count($op, (array) $request->input('actual', []), $request->user(), $request->boolean('finish'));

        return back()->with('status', $request->boolean('finish') ? 'Hitungan selesai; selisih diajukan ke Finance.' : 'Hitungan disimpan.');
    }

    public function decideOpname(Request $request, string $id)
    {
        $op = DB::table('warehouse_opnames')->where('id', $id)->first() ?? abort(404);
        $approve = $request->input('decision') !== 'reject';
        W::decideOpname($op, $request->user(), $approve, $request->input('reason'));

        return back()->with('status', $approve ? 'Selisih opname disetujui dan diterapkan. Gudang dibuka.' : 'Selisih ditolak; gudang menghitung ulang.');
    }

    public function storeDisposal(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'batch_no' => 'required|string', 'qty' => 'required|numeric|gt:0', 'reason' => 'required|string|max:300', 'location' => 'nullable|in:quarantine']);
        W::requestDisposal($d, $request->user());

        return back()->with('status', 'Pemusnahan diajukan ke Owner.');
    }

    public function decideDisposal(Request $request, string $id)
    {
        $d = DB::table('disposals')->where('id', $id)->first() ?? abort(404);
        W::decideDisposal($d, $request->user(), $request->input('decision') !== 'reject');

        return back()->with('status', 'Keputusan pemusnahan disimpan.');
    }

    public function completeDisposal(Request $request, string $id)
    {
        $d = DB::table('disposals')->where('id', $id)->first() ?? abort(404);
        $request->validate(['ba_file' => 'nullable|file|max:10240', 'ba_date' => 'nullable|date', 'witnesses' => 'nullable|string|max:300', 'method' => 'nullable|string|max:200']);
        $path = $request->file('ba_file')?->store('disposals', 'local');
        if ($path) {
            $request->validate(['ba_date' => 'required|date', 'witnesses' => 'required|string', 'method' => 'required|string']);
        }
        W::completeDisposal($d, ['ba_file' => $path, 'ba_date' => $request->input('ba_date'), 'witnesses' => $request->input('witnesses'), 'method' => $request->input('method')]);

        return back()->with('status', 'Pemusnahan selesai; stok keluar.');
    }

    public function storeAdjustment(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'batch_no' => 'required|string', 'qty' => 'required|numeric|not_in:0', 'reason' => 'required|string|max:300', 'expiry' => 'nullable|date']);
        W::requestAdjustment($d, $request->user());

        return back()->with('status', 'Penyesuaian diajukan ke Finance.');
    }

    public function decideAdjustment(Request $request, string $id)
    {
        $a = DB::table('stock_adjustments')->where('id', $id)->first() ?? abort(404);
        W::decideAdjustment($a, $request->user(), $request->input('decision') !== 'reject');

        return back()->with('status', 'Keputusan penyesuaian disimpan.');
    }
}
