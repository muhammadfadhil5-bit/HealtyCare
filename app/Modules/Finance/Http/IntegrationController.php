<?php

namespace App\Modules\Finance\Http;

use App\Core\Integration\IntegrationService as I;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Spec Integrasi Antar Departemen: halaman Finance untuk rekap fee, harga paket, aset GA, dan rekonsiliasi. */
class IntegrationController extends Controller
{
    public function verifyFees(Request $request)
    {
        $d = $request->validate(['period' => 'required|date_format:Y-m']);
        $n = I::verifyFees($d['period'], $request->user());

        return back()->with('status', "Rekap fee s.d. {$d['period']} disahkan ($n tindakan). Fee masuk slip gaji saat payroll dihitung.");
    }

    public function packages()
    {
        return view('finance::packages', ['rows' => Entity::for('packages')->newQuery()->orderByRaw("case when approval_status = 'pending' then 0 else 1 end")->latest('updated_at')->limit(100)->get()]);
    }

    public function decidePackage(Request $request, string $id)
    {
        $approve = $request->input('decision') !== 'reject';
        I::decidePackage($id, $approve, $request->input('reason'), $request->user());

        return back()->with('status', $approve ? 'Harga paket disetujui; paket aktif dan dikirim ke outlet.' : 'Paket dikembalikan ke Marketing.');
    }

    public function assets()
    {
        return view('finance::assets', ['rows' => Entity::for('ga_assets')->newQuery()->whereNotNull('asset_status')->latest('updated_at')->limit(100)->get(),
            'po' => DB::table('e_purchase_orders')->pluck('po_no', 'id')]);
    }

    public function decideAsset(Request $request, string $id)
    {
        if ($request->input('decision') === 'reject') {
            I::rejectAsset($id, $request->validate(['reason' => 'required|string|max:300'])['reason']);

            return back()->with('status', 'Barang tetap sebagai inventaris GA.');
        }
        $d = $request->validate(['cost' => 'required|numeric|gt:0', 'life_months' => 'required|integer|min:1']);
        I::confirmAsset($id, (float) $d['cost'], (int) $d['life_months'], $request->user());

        return back()->with('status', 'Barang masuk daftar aset tetap dan disusutkan mulai bulan berikutnya.');
    }

    public function reconcile(Request $request)
    {
        $period = $request->query('period', now()->subMonth()->format('Y-m'));
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $period), 422);
        I::reconcile($period);

        return view('finance::reconcile', ['period' => $period, 'rows' => DB::table('reconciliation_items')->where('period', $period)->orderBy('code')->orderBy('scope')->get(),
            'unexplained' => I::unexplained($period), 'exceptions' => DB::table('period_exceptions')->where('status', 'open')->get()]);
    }

    public function note(Request $request, int $id)
    {
        I::noteItem($id, $request->validate(['note' => 'required|string|max:300'])['note'], $request->user());

        return back()->with('status', 'Keterangan selisih disimpan.');
    }
}
