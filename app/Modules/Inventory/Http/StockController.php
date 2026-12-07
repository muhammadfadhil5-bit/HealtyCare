<?php

namespace App\Modules\Inventory\Http;

use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function index()
    {
        $outletId = CurrentOutlet::id();
        $items = Entity::for('items')->newQuery()->where('is_active', true)->orderBy('name')->get();
        $rows = $items->map(function ($i) use ($outletId) {
            $bal = StockService::balance($outletId, $i->id);

            return ['item' => $i, 'balance' => $bal, 'low' => $bal < (float) $i->min_stock, 'batches' => StockService::batches($outletId, $i->id)];
        });

        return view('inventory::index', [
            'rows' => $rows,
            'incoming' => Entity::for('distributions')->newQuery()->where('outlet_id', $outletId)->where('status', 'sent')->get(),
            'itemNames' => $items->pluck('name', 'id'),
            'soon' => now()->addDays(90)->toDateString(),
        ]);
    }

    /** Terima kiriman Gudang Pusat: stok masuk, status distribusi menjadi "diterima" (dikirim balik ke cloud lewat sync). */
    public function receive(string $id)
    {
        $outletId = CurrentOutlet::id();
        $dist = Entity::for('distributions')->newQuery()->where('outlet_id', $outletId)->findOrFail($id);
        abort_unless($dist->status === 'sent', 409, 'Distribusi sudah diproses.');

        DB::transaction(function () use ($dist, $outletId) {
            StockService::receive($outletId, $dist->item_id, (float) $dist->qty, $dist->batch_no, $dist->expiry, 'distribution_in', 'distribution', $dist->dist_no);
            $dist->update(['status' => 'received']);
        });

        return back()->with('status', 'Barang diterima.');
    }

    /** Retur outlet WAJIB ke Gudang Pusat dulu (tidak ke supplier). */
    public function returnToCentral(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'batch_no' => 'required|string', 'qty' => 'required|numeric|gt:0', 'reason' => 'required|string|max:200']);
        $outletId = CurrentOutlet::id();

        DB::transaction(function () use ($d, $outletId) {
            StockService::issue($outletId, $d['item_id'], (float) $d['qty'], 'return_to_central', 'stock_return', null, $d['reason'], $d['batch_no']);
            Entity::for('stock_returns')->newQuery()->create($d + ['outlet_id' => $outletId, 'status' => 'returned', 'is_active' => true]);
        });

        return back()->with('status', 'Retur dicatat dan dikirim ke Gudang Pusat.');
    }

    /** Stok opname: selisih fisik vs sistem diterapkan sebagai penyesuaian (ledger), bukan mengubah angka lama. */
    public function opname(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'batch_no' => 'required|string', 'actual_qty' => 'required|numeric|min:0', 'notes' => 'nullable|string|max:200']);
        $outletId = CurrentOutlet::id();
        $row = collect(StockService::batches($outletId, $d['item_id']))->firstWhere('batch_no', $d['batch_no']);
        abort_unless($row, 422, 'Batch tidak ditemukan di stok outlet ini.');

        $o = Entity::for('stock_opnames')->newQuery()->create(['date' => today()->toDateString(), 'item_id' => $d['item_id'], 'batch_no' => $d['batch_no'], 'system_qty' => $row['qty'], 'actual_qty' => $d['actual_qty'], 'applied' => false, 'notes' => $d['notes'] ?? null, 'outlet_id' => $outletId, 'is_active' => true]);
        $this->applyOpname($o, $row);

        return back()->with('status', 'Opname diterapkan.');
    }

    private function applyOpname($o, array $row): void
    {
        $diff = round((float) $o->actual_qty - (float) $o->system_qty, 2);
        DB::transaction(function () use ($o, $row, $diff) {
            if ($diff > 0) {
                StockService::receive($o->outlet_id, $o->item_id, $diff, $o->batch_no, $row['expiry'], 'adjustment_in', 'stock_opname', $o->id, $o->notes);
            } elseif ($diff < 0) {
                StockService::issue($o->outlet_id, $o->item_id, abs($diff), 'adjustment_out', 'stock_opname', $o->id, $o->notes, $o->batch_no);
            }
            $o->update(['applied' => true]);
        });
    }

    public function minRequest(Request $request)
    {
        $d = $request->validate(['item_id' => 'required|string', 'qty' => 'required|numeric|gt:0', 'notes' => 'nullable|string|max:200']);
        Entity::for('stock_requests')->newQuery()->create($d + ['outlet_id' => CurrentOutlet::id(), 'status' => 'requested', 'is_active' => true]);

        return back()->with('status', 'Permintaan dikirim ke Gudang Pusat.');
    }
}
