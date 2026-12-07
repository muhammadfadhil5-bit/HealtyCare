<?php

namespace App\Modules\PosApotek\Http;

use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Models\Entity;
use App\Models\PosSale;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class PosController extends Controller
{
    public function index()
    {
        $outletId = CurrentOutlet::id();
        $items = Entity::for('items')->newQuery()->where('is_active', true)->orderBy('name')->get()
            ->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'price' => (float) $i->price_sell, 'stock' => StockService::balance($outletId, $i->id)])->filter(fn ($i) => $i['stock'] > 0)->values();

        return view('posapotek::index', ['items' => $items, 'sales' => PosSale::latest()->limit(20)->get(), 'methods' => config('erp.payment_methods')]);
    }

    public function store(Request $request)
    {
        $in = $request->validate([
            'lines' => 'required|array', 'lines.*.item_id' => 'nullable|string', 'lines.*.qty' => 'nullable|numeric|gt:0',
            'pay' => 'required|array', 'pay.*.method' => 'nullable|string', 'pay.*.amount' => 'nullable|numeric|gt:0',
        ]);
        $lines = array_values(array_filter($in['lines'], fn ($l) => ! empty($l['item_id']) && ! empty($l['qty'])));
        $pays = array_values(array_filter($in['pay'], fn ($p) => ! empty($p['method']) && ! empty($p['amount'])));
        abort_if(empty($lines), 422, 'Pilih minimal satu barang.');
        foreach ($pays as $p) {
            abort_unless(array_key_exists($p['method'], config('erp.payment_methods')), 422, 'Metode bayar tidak dikenal.');
        }
        $outletId = CurrentOutlet::id();

        $sale = DB::transaction(function () use ($lines, $pays, $outletId, $request) {
            $number = 'POS-'.now()->format('ymd').'-'.str_pad((string) CurrentOutlet::next("pos:$outletId:".now()->format('ymd')), 4, '0', STR_PAD_LEFT);
            $items = [];
            $total = 0;
            foreach ($lines as $l) {
                $item = Entity::for('items')->newQuery()->findOrFail($l['item_id']);
                $qty = (float) $l['qty'];
                $moves = StockService::issue($outletId, $item->id, $qty, 'pos_sale', 'pos_sale', $number, $item->name);
                $amount = round($qty * (float) $item->price_sell, 2);
                $items[] = ['item_id' => $item->id, 'name' => $item->name, 'qty' => $qty, 'price' => (float) $item->price_sell, 'amount' => $amount, 'movements' => $moves];
                $total += $amount;
            }
            $paid = array_sum(array_column($pays, 'amount'));
            abort_if($paid + 0.001 < $total, 422, 'Pembayaran kurang dari total (Rp '.number_format($total, 0, ',', '.').').');

            // Kelebihan hanya boleh dari tunai (kembalian)
            $nonCash = array_sum(array_map(fn ($p) => $p['method'] === 'tunai' ? 0 : $p['amount'], $pays));
            abort_if($nonCash > $total + 0.001, 422, 'Pembayaran non-tunai melebihi total.');

            return PosSale::create(['outlet_id' => $outletId, 'number' => $number, 'total' => $total, 'items' => $items, 'payments' => $pays, 'cashier_id' => $request->user()->id]);
        });

        return redirect()->route('pos.show', $sale)->with('status', 'Penjualan '.$sale->number.' selesai.');
    }

    public function show(PosSale $sale)
    {
        return view('posapotek::show', ['sale' => $sale]);
    }

    /** Void = stok dikembalikan lewat ledger (baris baru), penjualan asli tetap tercatat. */
    public function void(Request $request, PosSale $sale)
    {
        $reason = $request->validate(['reason' => 'required|string|max:300'])['reason'];
        abort_if($sale->status === 'void', 409, 'Sudah void.');

        DB::transaction(function () use ($sale, $reason, $request) {
            foreach ($sale->items as $it) {
                foreach ($it['movements'] as $m) {
                    StockService::receive($sale->outlet_id, $it['item_id'], (float) $m['qty'], $m['batch_no'], $m['expiry'], 'void_reversal', 'pos_sale', $sale->number, $reason);
                }
            }
            $sale->update(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $request->user()->id]);
        });

        return back()->with('status', 'Penjualan di-void, stok dikembalikan.');
    }
}
