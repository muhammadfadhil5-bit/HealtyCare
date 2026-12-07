<?php

namespace App\Modules\Billing\Http;

use App\Core\Billing\CashierService;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Support\PageSize;
use App\Models\BillingRequest;
use App\Models\CashierShift;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Kasir & split bill (Spec Kasir dan Split Bill 5–7). */
class CashierController extends Controller
{
    public const FILTERS = ['unpaid' => 'Belum dibayar', 'partial' => 'Sebagian dibayar', 'paid' => 'Lunas hari ini'];

    /** 6.2 Daftar Tagihan. */
    public function index(Request $request)
    {
        $f = array_key_exists($request->query('f'), self::FILTERS) ? $request->query('f') : 'unpaid';
        $q = trim((string) $request->query('q'));
        $invoices = Invoice::with(['visit.patient', 'visit.doctor', 'payments', 'items'])->where('outlet_id', CurrentOutlet::id())->where('status', '!=', 'void')
            ->when($f === 'unpaid', fn ($w) => $w->where('status', 'open')->whereDoesntHave('payments'))
            ->when($f === 'partial', fn ($w) => $w->where('status', 'open')->whereHas('payments'))
            ->when($f === 'paid', fn ($w) => $w->where('status', 'paid')->whereDate('updated_at', today()))
            ->when($q !== '', fn ($w) => $w->whereHas('visit', fn ($v) => $v->where(function ($x) use ($q) {
                $x->whereHas('patient', fn ($p) => $p->where('name', 'like', "%$q%")->orWhere('mrn', $q));
                if (preg_match('/^([A-Za-z])-?0*(\d+)$/', $q, $m)) { // tiket, mis. A008 / A-008
                    $x->orWhere(fn ($t) => (strtoupper($m[1]) === 'G' ? $t->where('poli', 'igd') : $t->where('poli', 'like', strtolower($m[1]).'%'))->where('queue_no', (int) $m[2]));
                }
            })))
            ->latest()->paginate(PageSize::from($request))->withQueryString();

        return view('billing::cashier.index', ['invoices' => $invoices, 'f' => $f, 'q' => $q, 'shift' => CashierShift::openFor($request->user()->id),
            'pendingApprovals' => $request->user()->can('billing.void') ? BillingRequest::where('outlet_id', CurrentOutlet::id())->where('status', 'pending')->count() : 0]);
    }

    /** 6.3 Pembayaran Tagihan. */
    public function show(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->outlet_id === CurrentOutlet::id(), 404);
        $invoice->load('items', 'payments', 'visit.patient');
        $requests = BillingRequest::with('requester', 'decider')->where('invoice_id', $invoice->id)->latest()->get();
        $drugs = Entity::for('items')->newQuery()->where('is_active', true)->where('category', 'obat')->orderBy('name')->get(['id', 'name', 'price_sell']);

        return view('billing::cashier.show', ['invoice' => $invoice, 'shift' => CashierShift::openFor($request->user()->id), 'requests' => $requests,
            'methods' => config('erp.cashier_methods'), 'drugs' => $drugs, 'coverageByItem' => $this->coverageByItem($invoice),
            'rx' => $invoice->visit_id ? \App\Models\Dispensing::where('visit_id', $invoice->visit_id)->first() : null]);
    }

    // ---- Spec Farmasi Klinik 5.1: Validasi Resep oleh kasir (K30) ----

    private function rxOwn(\App\Models\Dispensing $d): void
    {
        abort_unless($d->outlet_id === CurrentOutlet::id(), 404);
    }

    public function rxSubstitute(Request $request, \App\Models\Dispensing $dispensing, int $line)
    {
        $this->rxOwn($dispensing);
        \App\Core\Pharmacy\PharmacyService::substitute($dispensing, $line, $request->all(), $request->user());

        return back()->with('status', 'Obat diganti. Resep asli tetap tersimpan.');
    }

    public function rxConsult(Request $request, \App\Models\Dispensing $dispensing, int $line)
    {
        $this->rxOwn($dispensing);
        \App\Core\Pharmacy\PharmacyService::consult($dispensing, $line, $request->all() + ['doctor_id' => $request->input('consult_doctor_id')], $request->user());

        return back()->with('status', $request->input('decision') === 'dihentikan' ? 'Obat dihentikan dan dikeluarkan dari tagihan.' : 'Hasil konsultasi dokter tercatat.'
            .($request->input('decision') === 'diganti' ? ' Lanjutkan dengan Ganti Obat.' : ''));
    }

    public function rxReturn(Request $request, \App\Models\Dispensing $dispensing, int $line)
    {
        $this->rxOwn($dispensing);
        \App\Core\Pharmacy\PharmacyService::requestReturn($dispensing, $line, $request->all(), $request->user());

        return back()->with('status', 'Retur obat diajukan. Menunggu persetujuan supervisor.');
    }

    /** Per item: [penjamin => nominal] dari hasil C40. */
    private function coverageByItem(Invoice $invoice): array
    {
        $map = [];
        foreach ($invoice->coverage ?? [] as $c) {
            foreach ($c['lines'] ?? [] as $l) {
                $map[$l['description']][] = ['label' => $c['label'], 'amount' => $l['amount'], 'percent' => $l['percent']];
            }
        }

        return $map;
    }

    public function accept(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->outlet_id === CurrentOutlet::id(), 404);
        $receipt = CashierService::accept($invoice, (array) $request->input('rows', []), $request->user());
        $invoice->refresh();

        return redirect()->route('billing.show', $invoice)->with('status', ($invoice->status === 'paid' ? 'Lunas.' : 'Pembayaran sebagian tercatat. Sisa '.CashierService::rp($invoice->remaining).'.').' Kwitansi '.$receipt)
            ->with('print_receipt', $receipt);
    }

    /** 11 Kwitansi gabungan; cetak ulang bertanda SALINAN ke-N. */
    public function receipt(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->outlet_id === CurrentOutlet::id(), 404);
        $no = $request->query('no') ?? Payment::where('invoice_id', $invoice->id)->where('kind', 'payment')->whereNotNull('receipt_no')->latest('paid_at')->value('receipt_no');
        $pays = Payment::where('invoice_id', $invoice->id)->where('receipt_no', $no)->get();
        $copy = null;
        if ($pays->isNotEmpty()) {
            $first = $pays->first();
            $copy = $first->print_count > 0 ? $first->print_count : null;
            Payment::where('receipt_no', $no)->increment('print_count');
        }

        return view('billing::cashier.receipt', ['invoice' => $invoice->load('items', 'visit.patient'), 'pays' => $pays, 'no' => $no, 'copy' => $copy,
            'coverageByItem' => $this->coverageByItem($invoice), 'outlet' => CurrentOutlet::get()]);
    }

    // ---- Deposit & settlement rawat inap (Spec Rawat Inap 7, 12) ----

    public function deposits()
    {
        $reqs = \App\Models\RoomRequest::with('patient')->where('outlet_id', CurrentOutlet::id())->where('status', 'accepted')->where('payer_type', 'umum')->get()
            ->reject(fn ($r) => \App\Core\Inpatient\InpatientService::depositSettled($r));
        $adms = \App\Models\Admission::with('patient')->where('outlet_id', CurrentOutlet::id())->whereIn('status', ['admitted', 'discharge_ok'])->whereNotNull('checked_in_at')->get()
            ->filter(fn ($a) => \App\Models\Visit::whereKey($a->visit_id)->value('payer_type') === 'umum' && ! \App\Core\Inpatient\InpatientService::depositSettled($a));

        return view('billing::cashier.deposits', ['reqs' => $reqs, 'adms' => $adms, 'shift' => CashierShift::openFor(auth()->id())]);
    }

    public function deposit(Request $request, Invoice $invoice)
    {
        abort_unless($invoice->outlet_id === CurrentOutlet::id(), 404);
        $p = \App\Core\Inpatient\InpatientService::payDeposit($invoice, $request->all(), $request->user());

        return back()->with('status', 'Deposit '.CashierService::rp((float) $p->amount).' diterima. Bukti '.$p->receipt_no.'.');
    }

    public function settle(Request $request, \App\Models\Admission $admission)
    {
        abort_unless($admission->outlet_id === CurrentOutlet::id(), 404);
        \App\Core\Inpatient\InpatientService::settle($admission, $request->input('refund_method'), $request->user());
        $inv = Invoice::find($admission->invoice_id);

        return redirect()->route('billing.show', $inv)->with('status', 'Settlement selesai. '.($inv->status === 'paid' ? 'Folio lunas; perawat bisa check-out.' : 'Sisa '.CashierService::rp($inv->remaining).' dibayar lewat Terima Pembayaran.'));
    }

    // ---- Shift ----

    public function shift(Request $request)
    {
        $shift = CashierShift::openFor($request->user()->id);

        return view('billing::cashier.shift', ['shift' => $shift, 'summary' => $shift ? CashierService::shiftSummary($shift) : null,
            'recent' => CashierShift::where('cashier_id', $request->user()->id)->where('status', '!=', 'open')->latest('opened_at')->limit(10)->get()]);
    }

    public function openShift(Request $request)
    {
        $d = $request->validate(['opening_cash' => 'required|numeric|min:0'], ['opening_cash.required' => 'Isi modal awal tunai.', 'opening_cash.min' => 'Modal awal tidak boleh negatif.']);
        CashierService::openShift($request->user(), (float) $d['opening_cash']);

        return redirect()->route('billing.index')->with('status', 'Shift dibuka.');
    }

    public function closeShift(Request $request)
    {
        $shift = CashierShift::openFor($request->user()->id) ?? abort(409, 'Tidak ada shift terbuka.');
        CashierService::closeShift($shift, $request->input('counted_cash'), $request->input('difference_reason'));

        return redirect()->route('billing.shift')->with('status', 'Shift ditutup. Rekap siap disetor.');
    }

    // ---- Riwayat pembayaran ----

    public function history(Request $request)
    {
        $pays = Payment::with('invoice.visit.patient')->where('cashier_id', $request->user()->id)->whereIn('kind', ['payment'])
            ->whereDate('paid_at', $request->query('date', today()->toDateString()))->latest('paid_at')->get()->groupBy('receipt_no');

        return view('billing::cashier.history', ['groups' => $pays]);
    }

    // ---- Pengajuan & persetujuan ----

    public function request(Request $request, Invoice $invoice, string $type)
    {
        abort_unless($invoice->outlet_id === CurrentOutlet::id() && isset(BillingRequest::TYPES[$type]), 404);
        CashierService::request($invoice, $type, $request->all(), $request->user());

        return back()->with('status', BillingRequest::TYPES[$type].' diajukan, menunggu persetujuan supervisor.');
    }

    public function approvals()
    {
        return view('billing::cashier.approvals', ['requests' => BillingRequest::with('invoice.visit.patient', 'payment', 'requester', 'decider')
            ->where('outlet_id', CurrentOutlet::id())->orderByRaw("status = 'pending' desc")->latest()->limit(50)->get()]);
    }

    public function decide(Request $request, BillingRequest $billingRequest)
    {
        abort_unless($billingRequest->outlet_id === CurrentOutlet::id(), 404);
        CashierService::decide($billingRequest, $request->input('decision') === 'approve', $request->user(), $request->input('reject_reason'));

        return back()->with('status', 'Keputusan tersimpan.');
    }

    public function substitute(Request $request, InvoiceItem $item)
    {
        abort_unless($item->invoice->outlet_id === CurrentOutlet::id(), 404);
        $request->validate(['item_id' => 'required|string'], ['item_id.required' => 'Pilih obat pengganti.']);
        CashierService::substitute($item, $request->input('item_id'), $request->user());

        return back()->with('status', 'Obat diganti. Harga untuk pasien tetap.');
    }
}
