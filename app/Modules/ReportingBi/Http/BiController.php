<?php

namespace App\Modules\ReportingBi\Http;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Laporan lintas outlet dari data yang sudah tersinkron ke cloud (patients, visits, invoices, payments). */
class BiController extends Controller
{
    public function __invoke()
    {
        $month = now()->startOfMonth();
        $outlets = DB::table('outlets')->orderBy('name')->get(['id', 'name', 'status']);

        $visitsToday = DB::table('visits')->whereDate('visit_date', today())->where('status', '!=', 'cancelled')->groupBy('outlet_id')->selectRaw('outlet_id, count(*) c')->pluck('c', 'outlet_id');
        $visitsMonth = DB::table('visits')->where('visit_date', '>=', $month->toDateString())->where('status', '!=', 'cancelled')->groupBy('outlet_id')->selectRaw('outlet_id, count(*) c')->pluck('c', 'outlet_id');
        $billed = DB::table('invoices')->where('status', '!=', 'void')->where('created_at', '>=', $month)->groupBy('outlet_id')->selectRaw('outlet_id, sum(total) s')->pluck('s', 'outlet_id');
        $collected = DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->where('payments.paid_at', '>=', $month)->groupBy('invoices.outlet_id')->selectRaw('invoices.outlet_id as outlet_id, sum(payments.amount) s')->pluck('s', 'outlet_id');
        $byMethod = DB::table('payments')->where('paid_at', '>=', $month)->groupBy('method')->selectRaw('method, sum(amount) s')->pluck('s', 'method');

        return view('reportingbi::index', compact('outlets', 'visitsToday', 'visitsMonth', 'billed', 'collected', 'byMethod'));
    }

    public function export()
    {
        $month = now()->startOfMonth();
        $rows = DB::table('outlets')->orderBy('name')->get(['id', 'name'])->map(fn ($o) => [
            $o->name,
            DB::table('visits')->where('outlet_id', $o->id)->where('visit_date', '>=', $month->toDateString())->where('status', '!=', 'cancelled')->count(),
            (float) DB::table('invoices')->where('outlet_id', $o->id)->where('status', '!=', 'void')->where('created_at', '>=', $month)->sum('total'),
        ]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Outlet', 'Kunjungan bulan ini', 'Ditagih bulan ini']);
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, 'laporan-outlet-'.now()->format('Ym').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
