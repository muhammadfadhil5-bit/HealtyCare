<?php

namespace App\Modules\Billing\Http;

use App\Core\Billing\BillingService;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class BillingController extends Controller
{
    public function addItem(Request $request, Invoice $invoice)
    {
        $d = $request->validate(['description' => 'required|string|max:200', 'qty' => 'required|integer|min:1|max:999', 'unit_price' => 'required|numeric|min:0']);
        BillingService::addItem($invoice, null, $d['description'], (int) $d['qty'], (float) $d['unit_price']);

        return back()->with('status', 'Item ditambahkan.');
    }

    public function void(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->role === 'cashier', 403);
        $d = $request->validate(['reason' => 'required|string|max:300']);
        BillingService::void($invoice, $d['reason'], $request->user()->id);

        return back()->with('status', 'Tagihan di-void.');
    }

    public function reopen(Request $request, Invoice $invoice)
    {
        $actor = $request->user();
        abort_unless($actor->role === 'outlet_admin' && $actor->account_type === 'OUTLET' && $invoice->outlet_id === $actor->outlet_id, 403);
        $data = $request->validate(['reason' => 'required|string|max:300']);
        BillingService::reopen($invoice, $data['reason'], $actor->id);

        return back()->with('status', 'Tagihan dibuka kembali.');
    }
}
