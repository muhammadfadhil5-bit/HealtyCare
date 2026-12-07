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
            'pendingOpnames' => Entity::for('stock_opnames')->newQuery()->where('outlet_id', $outletId)->where('status', 'pending')->get(),
        ]);
    }

    /** Terima kiriman Gudang Pusat: stok masuk, status distribusi menjadi "diterima" (dikirim balik ke cloud lewat sync). */
    /** Spec Gudang Pusat §4.2.5: terima per baris dengan jumlah diterima, rusak, dan catatan; yang rusak tidak masuk stok jual. */
    public function receive(Request $request, string $id)
    {
        $outletId = CurrentOutlet::id();
        $dist = Entity::for('distributions')->newQuery()->where('outlet_id', $outletId)->findOrFail($id);
        abort_unless($dist->status === 'sent', 409, 'Distribusi sudah diproses.');
        $d = $request->validate(['received_qty' => 'nullable|numeric|min:0', 'damaged_qty' => 'nullable|numeric|min:0', 'diff_note' => 'nullable|string|max:200']);
        $got = (float) ($d['received_qty'] ?? $dist->qty);
        $bad = min((float) ($d['damaged_qty'] ?? 0), $got);
        $diff = abs($got - (float) $dist->qty) > 0.0001 || $bad > 0;
        if ($diff && blank($d['diff_note'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['diff_note' => 'Ada selisih. Isi catatan selisih.']);
        }

        DB::transaction(function () use ($dist, $outletId, $got, $bad, $diff, $d) {
            if ($got - $bad > 0) {
                StockService::receive($outletId, $dist->item_id, $got - $bad, $dist->batch_no, $dist->expiry, 'distribution_in', 'distribution', $dist->dist_no);
            }
            $dist->update(['status' => $diff ? 'received_diff' : 'received', 'received_qty' => $got, 'damaged_qty' => $bad, 'diff_note' => $diff ? $d['diff_note'] : null]);
            \App\Core\Inventory\WarehouseService::onDistributionReceived($dist);
        });

        return back()->with('status', $diff ? 'Barang diterima dengan selisih; Gudang Pusat akan menyelesaikan.' : 'Barang diterima.');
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

        // Spec Gudang Pusat K1: opname outlet menunggu persetujuan Admin Outlet; stok belum berubah.
        Entity::for('stock_opnames')->newQuery()->create(['date' => today()->toDateString(), 'item_id' => $d['item_id'], 'batch_no' => $d['batch_no'], 'system_qty' => $row['qty'], 'actual_qty' => $d['actual_qty'], 'applied' => false, 'notes' => $d['notes'] ?? null, 'outlet_id' => $outletId, 'status' => 'pending', 'requested_by' => (string) $request->user()->id, 'is_active' => true]);

        return back()->with('status', 'Opname diajukan; menunggu persetujuan Admin Outlet.');
    }

    public function decideOpname(Request $request, string $id)
    {
        $o = Entity::for('stock_opnames')->newQuery()->where('outlet_id', CurrentOutlet::id())->findOrFail($id);
        abort_unless($o->status === 'pending', 409, 'Opname sudah diputuskan.');
        if ((string) $o->requested_by === (string) $request->user()->id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['approve' => 'Anda tidak dapat menyetujui pengajuan Anda sendiri.']);
        }
        if ($request->input('decision') === 'reject') {
            $o->update(['status' => 'rejected', 'approved_by' => (string) $request->user()->id]);

            return back()->with('status', 'Opname ditolak; stok tidak berubah.');
        }
        $row = collect(StockService::batches($o->outlet_id, $o->item_id))->firstWhere('batch_no', $o->batch_no) ?? ['expiry' => DB::table('stock_movements')->where('batch_no', $o->batch_no)->value('expiry')];
        $this->applyOpname($o, $row);
        $o->update(['status' => 'approved', 'approved_by' => (string) $request->user()->id]);

        return back()->with('status', 'Opname disetujui dan diterapkan.');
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
