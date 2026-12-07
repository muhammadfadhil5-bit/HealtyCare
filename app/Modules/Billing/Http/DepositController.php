<?php

namespace App\Modules\Billing\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Models\CashDeposit;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Laporan setor kasir: tunai yang diterima kasir hari ini dibanding uang yang disetor. */
class DepositController extends Controller
{
    private function expected(int $cashierId, string $date): float
    {
        $invoiceCash = (float) Payment::where('cashier_id', $cashierId)->where('method', 'tunai')->whereDate('paid_at', $date)->sum('amount');

        // Penjualan POS: tunai bersih = total - bagian non-tunai (kembalian tidak dihitung)
        $posCash = 0.0;
        foreach (\App\Models\PosSale::where('cashier_id', $cashierId)->where('status', 'completed')->whereDate('created_at', $date)->get() as $sale) {
            $nonCash = collect($sale->payments)->where('method', '!=', 'tunai')->sum('amount');
            $posCash += max(0, (float) $sale->total - $nonCash);
        }

        return round($invoiceCash + $posCash, 2);
    }

    public function index(Request $request)
    {
        $user = $request->user();

        return view('billing::deposits', [
            'expectedToday' => $this->expected($user->id, today()->toDateString()),
            'todayDeposit' => CashDeposit::where('cashier_id', $user->id)->whereDate('business_date', today())->first(),
            'deposits' => CashDeposit::with('cashier')->latest('business_date')->limit(30)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['actual' => 'required|numeric|min:0', 'note' => 'nullable|string|max:300']);
        $user = $request->user();
        $date = today()->toDateString();

        if (CashDeposit::where('cashier_id', $user->id)->whereDate('business_date', $date)->exists()) {
            return back()->withErrors(['actual' => 'Setoran hari ini sudah dicatat. Koreksi lewat catatan admin.']);
        }

        CashDeposit::create([
            'outlet_id' => CurrentOutlet::id(), 'cashier_id' => $user->id, 'business_date' => $date,
            'expected' => $this->expected($user->id, $date), 'actual' => $d['actual'], 'note' => $d['note'] ?? null,
        ]);

        return back()->with('status', 'Setoran dicatat.');
    }
}
