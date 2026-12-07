<?php

namespace App\Modules\Pharmacy\Http;

use App\Core\Inventory\StockService;
use App\Core\Outlet\CurrentOutlet;
use App\Core\Pharmacy\DepotService;
use App\Core\Pharmacy\PharmacyService as PS;
use App\Models\Dispensing;
use App\Models\Entity;
use App\Models\PharmacyRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Spec Farmasi Klinik (K19): Antrian Farmasi, penyiapan, etiket, penyerahan, stok depo, permintaan barang. */
class PharmacyController extends Controller
{
    private function own(Dispensing $d): void
    {
        abort_unless($d->outlet_id === CurrentOutlet::id(), 404);
    }

    /** 5.2 Antrian Farmasi: hanya resep Lunas (rawat jalan) atau IGD. */
    public function index()
    {
        $list = Dispensing::with('visit.patient')->where('outlet_id', CurrentOutlet::id())->whereIn('status', ['queued', 'preparing', 'ready'])->orderBy('queued_at')->get();
        $done = Dispensing::with('visit.patient')->where('outlet_id', CurrentOutlet::id())->whereIn('status', ['dispensed', 'partially_returned'])->whereDate('dispensed_at', today())->latest('dispensed_at')->get();

        return view('pharmacy::index', ['list' => $list, 'done' => $done]);
    }

    public function show(Dispensing $dispensing)
    {
        $this->own($dispensing);
        abort_if($dispensing->status === 'awaiting_validation' && ! PS::isPaidOrIgd($dispensing), 409, 'Tagihan belum lunas. Resep belum bisa disiapkan.');

        return view('pharmacy::show', ['d' => $dispensing->load('visit.patient', 'preparer')]);
    }

    public function start(Request $request, Dispensing $dispensing)
    {
        $this->own($dispensing);
        PS::start($dispensing, $request->user());

        return redirect()->route('pharmacy.show', $dispensing);
    }

    public function finish(Request $request, Dispensing $dispensing)
    {
        $this->own($dispensing);
        PS::finish($dispensing, $request->user());

        return back()->with('status', 'Obat selesai disiapkan. Stok berkurang (FEFO).');
    }

    /** F7 Cetak Etiket: nama obat, jumlah, aturan pakai. */
    public function labels(Request $request, Dispensing $dispensing)
    {
        $this->own($dispensing);
        abort_unless(in_array($dispensing->status, ['preparing', 'ready', 'dispensed', 'partially_returned'], true), 409, 'Klik Siapkan dulu.');
        $dispensing->increment('labels_printed');

        return view('pharmacy::labels', ['d' => $dispensing]);
    }

    public function handOver(Request $request, Dispensing $dispensing)
    {
        $this->own($dispensing);
        PS::handOver($dispensing, $request->only('ticket', 'birth_date', 'picker', 'picker_name', 'picker_relation', 'counseling'), $request->user());

        return redirect()->route('pharmacy.index')->with('status', 'Obat diserahkan.');
    }

    // ---- Stok depo & permintaan ----

    public function stock()
    {
        $oid = CurrentOutlet::id();
        $soon = now()->addDays(DepotService::EXPIRY_WARN_DAYS)->toDateString();
        $rows = Entity::for('items')->newQuery()->where('is_active', true)->whereIn('category', ['obat', 'alkes', 'bhp'])->orderBy('name')->get()->map(fn ($i) => [
            'item' => $i, 'available' => StockService::available($oid, $i->id), 'batches' => StockService::batches($oid, $i->id), 'ward' => StockService::balance($oid, $i->id, 'ward')]);

        return view('pharmacy::stock', ['rows' => $rows, 'soon' => $soon, 'today' => today()->toDateString()]);
    }

    public function card(string $item)
    {
        $i = Entity::for('items')->newQuery()->findOrFail($item);
        $moves = DB::table('stock_movements')->where('outlet_id', CurrentOutlet::id())->where('item_id', $i->id)->orderBy('created_at')->get();

        return view('pharmacy::card', ['item' => $i, 'moves' => $moves]);
    }

    public function fillWard(Request $request)
    {
        DepotService::fillWard((string) $request->input('item_id'), $request->input('qty'), $request->user());

        return back()->with('status', 'Stok ruangan rawat inap terisi dari depo.');
    }

    public function requests()
    {
        DepotService::ensureDraft();

        return view('pharmacy::requests', ['list' => PharmacyRequest::where('outlet_id', CurrentOutlet::id())->latest()->limit(30)->get(),
            'incoming' => Entity::for('distributions')->newQuery()->where('outlet_id', CurrentOutlet::id())->where('status', 'sent')->get(),
            'items' => Entity::for('items')->newQuery()->pluck('name', 'id')]);
    }

    public function send(Request $request, PharmacyRequest $pharmacyRequest)
    {
        abort_unless($pharmacyRequest->outlet_id === CurrentOutlet::id(), 404);
        DepotService::send($pharmacyRequest, (array) $request->input('qty', []), $request->user());

        return back()->with('status', 'Permintaan dikirim ke gudang pusat.');
    }

    public function receive(Request $request)
    {
        $r = $request->filled('request_id') ? PharmacyRequest::where('outlet_id', CurrentOutlet::id())->findOrFail($request->input('request_id')) : null;
        $status = DepotService::receive($r, (array) $request->input('rows', []), $request->user());

        return back()->with('status', $status === 'received_diff' ? 'Kiriman diterima dengan selisih; selisih dilaporkan ke pusat.' : 'Kiriman diterima.');
    }
}
