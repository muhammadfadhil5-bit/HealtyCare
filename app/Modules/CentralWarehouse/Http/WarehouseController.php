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

    /** Barang dari supplier masuk ke Gudang Pusat. */
    public function receive(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'qty' => 'required|numeric|gt:0', 'batch_no' => 'required|string|max:50', 'expiry' => 'required|date|after:today', 'note' => 'nullable|string|max:200']);
        StockService::receive(null, $d['item_id'], (float) $d['qty'], $d['batch_no'], $d['expiry'], 'receipt_supplier', 'supplier', null, $d['note'] ?? null);

        return back()->with('status', 'Barang diterima di Gudang Pusat.');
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

    /** Terima PO: tiap baris wajib batch & kedaluwarsa. Total PO dihitung dari baris. */
    public function receivePo(Request $request, string $id)
    {
        $po = Entity::for('purchase_orders')->newQuery()->findOrFail($id);
        abort_unless($po->status === 'ordered', 409, 'PO tidak dalam status Dipesan.');
        $request->validate(['lines' => 'required|array', 'lines.*.qty' => 'required|numeric|gte:0', 'lines.*.batch_no' => 'required_with:lines.*.qty|nullable|string|max:50', 'lines.*.expiry' => 'nullable|date|after:today']);

        DB::transaction(function () use ($request, $po) {
            $total = 0;
            foreach (Entity::for('po_items')->newQuery()->where('po_id', $po->id)->get() as $line) {
                $in = $request->input('lines.'.$line->id);
                $qty = (float) ($in['qty'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                abort_if(empty($in['batch_no']) || empty($in['expiry']), 422, 'Batch dan tanggal kedaluwarsa wajib untuk setiap barang yang diterima.');
                StockService::receive(null, $line->item_id, $qty, $in['batch_no'], $in['expiry'], 'receipt_supplier', 'purchase_order', $po->po_no);
                $total += $qty * (float) $line->unit_price;
            }
            $po->update(['status' => 'received', 'total' => round($total, 2)]);
        });

        return redirect()->route('warehouse.index')->with('status', "PO {$po->po_no} diterima.");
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
