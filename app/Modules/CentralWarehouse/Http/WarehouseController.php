<?php

namespace App\Modules\CentralWarehouse\Http;

use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\Entity;
use App\Models\Outlet;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class WarehouseController extends Controller
{
    public function index()
    {
        $items = Entity::for('items')->newQuery()->where('is_active', true)->orderBy('name')->get();

        return view('centralwarehouse::index', [
            'items' => $items,
            'stock' => $items->map(fn ($i) => ['item' => $i, 'balance' => StockService::balance(null, $i->id), 'batches' => StockService::batches(null, $i->id)]),
            'outlets' => Outlet::where('status', 'active')->orderBy('name')->get(),
            'requests' => Entity::for('stock_requests')->newQuery()->latest()->limit(30)->get(),
            'pos' => Entity::for('purchase_orders')->newQuery()->where('status', 'ordered')->orderBy('order_date')->get(),
            'supplierNames' => Entity::for('suppliers')->newQuery()->pluck('name', 'id'),
            'returns' => Entity::for('stock_returns')->newQuery()->where('status', 'returned')->latest()->get(),
            'itemNames' => $items->pluck('name', 'id'),
            'outletNames' => Outlet::pluck('name', 'id'),
        ]);
    }

    /** Kirim ke outlet: stok pusat keluar FEFO, satu baris distribusi per batch. Outlet menerima lewat sync-pull. */
    public function distribute(Request $request)
    {
        $d = $request->validate(['outlet_id' => 'required|exists:outlets,id', 'item_id' => 'required|string', 'qty' => 'required|numeric|gt:0', 'notes' => 'nullable|string|max:200']);
        $this->send($d['outlet_id'], $d['item_id'], (float) $d['qty'], $d['notes'] ?? null);

        return back()->with('status', 'Distribusi dibuat dan menunggu diterima outlet.');
    }

    /** Penuhi permintaan outlet: kirim sesuai jumlah diminta, tandai dipenuhi. */
    public function fulfill(string $id)
    {
        $q = Entity::for('stock_requests')->newQuery()->findOrFail($id);
        abort_unless($q->status === 'requested', 409, 'Permintaan sudah diproses.');
        DB::transaction(function () use ($q) {
            $this->send($q->outlet_id, $q->item_id, (float) $q->qty, 'Memenuhi permintaan outlet');
            $q->update(['status' => 'fulfilled']);
        });

        return back()->with('status', 'Permintaan dipenuhi dan dikirim.');
    }

    private function send(string $outletId, string $itemId, float $qty, ?string $notes): void
    {
        DB::transaction(function () use ($outletId, $itemId, $qty, $notes) {
            $no = 'DST-'.now()->format('ymd').'-'.str_pad((string) CurrentOutlet::next('dist:'.now()->format('ymd')), 4, '0', STR_PAD_LEFT);
            $taken = StockService::issue(null, $itemId, $qty, 'distribution_out', 'distribution', $no, $notes);
            foreach ($taken as $t) {
                Entity::for('distributions')->newQuery()->create([
                    'dist_no' => $no, 'outlet_id' => $outletId, 'item_id' => $itemId, 'qty' => $t['qty'],
                    'batch_no' => $t['batch_no'], 'expiry' => $t['expiry'], 'status' => 'sent', 'notes' => $notes, 'is_active' => true,
                ]);
            }
        });
    }

    public function po(string $id)
    {
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);
        $items = Entity::for('po_items')->newQuery()->where('po_id', $id)->get();

        return view('centralwarehouse::po', ['po' => $po, 'lines' => $items, 'itemNames' => Entity::for('items')->newQuery()->pluck('name', 'id'), 'supplier' => Entity::for('suppliers')->newQuery()->find($po->supplier_id)?->name]);
    }

    /** Spec Purchasing §4.3: jumlah dan harga harus sama dengan PO; cocok → stok masuk, PO Diterima, hutang terbentuk. */
    public function receivePo(Request $request, string $id)
    {
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);
        $request->validate(['lines' => 'nullable|array', 'invoice_no' => 'nullable|string|max:60', 'lines.*.expiry' => 'nullable|date|after:today']);
        \App\Core\Procurement\ProcurementService::receive($po, (array) $request->input('lines', []), $request->input('invoice_no'), $request->user());

        return redirect()->route('warehouse.index')->with('status', "PO {$po->po_no} diterima; hutang tercatat di Keuangan.");
    }

    /** Spec Purchasing §4.5: Gudang Pusat mengajukan retur ke supplier. */
    public function requestSupplierReturn(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'batch_no' => 'required|string', 'qty' => 'required|numeric|gt:0', 'reason' => 'required|string|max:300']);
        \App\Core\Procurement\ProcurementService::requestReturn($d, $request->user());

        return back()->with('status', 'Retur ke supplier diajukan ke Purchasing.');
    }

    /** Retur dari outlet diterima pusat: stok pusat bertambah. */
    public function acceptReturn(string $id)
    {
        $r = Entity::for('stock_returns')->newQuery()->findOrFail($id);
        abort_unless($r->status === 'returned', 409, 'Retur sudah diproses.');
        $expiry = DB::table('stock_movements')->where('item_id', $r->item_id)->where('batch_no', $r->batch_no)->whereNotNull('expiry')->value('expiry');

        DB::transaction(function () use ($r, $expiry) {
            StockService::receive(null, $r->item_id, (float) $r->qty, $r->batch_no, $expiry, 'return_in', 'stock_return', $r->id, $r->reason);
            $r->update(['status' => 'received_by_central']);
        });

        return back()->with('status', 'Retur diterima Gudang Pusat.');
    }
}
