<?php

namespace App\Modules\Insurance\Http;

use App\Core\Entities\EntityRegistry;
use App\Core\Support\PageSize;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Klaim dibuat dari tagihan yang sudah tersinkron ke cloud dan punya tanggungan penjamin. */
class ClaimController extends Controller
{
    /** Halaman depan modul: kartu ke Klaim dan data penjamin. */
    public function home()
    {
        $cards = [['Klaim', Entity::for('claims')->newQuery()->count().' klaim · '.$this->unclaimed()->count().' tagihan belum diklaim', route('claims.index')]];
        foreach (EntityRegistry::forModule('Insurance') as $k => $e) {
            if ($k !== 'claims' && in_array($e['mode'] ?? 'both', ['both', config('erp.mode')], true)) {
                $cards[] = [$e['label'], \Illuminate\Support\Facades\DB::table('e_'.$k)->count().' data · '.count($e['fields']).' kolom', route('entity.index', $k)];
            }
        }

        return view('insurance::home', ['cards' => $cards]);
    }

    public function index(Request $request)
    {
        $claims = Entity::for('claims')->newQuery()->latest()->paginate(PageSize::from($request))->withQueryString();

        return view('insurance::index', [
            'claims' => $claims, 'insurers' => Entity::for('insurers')->newQuery()->pluck('name', 'id'),
            'pending' => $this->unclaimed()->count(), 'entities' => EntityRegistry::forModule('Insurance'),
        ]);
    }

    public function generate()
    {
        $n = 0;
        foreach ($this->unclaimed() as $inv) {
            foreach (json_decode($inv->coverage, true) ?: [] as $c) {
                if (empty($c['insurer_id']) || Entity::for('claims')->newQuery()->where('invoice_number', $inv->number)->where('insurer_id', $c['insurer_id'])->exists()) {
                    continue;
                }
                Entity::for('claims')->newQuery()->create(['invoice_number' => $inv->number, 'insurer_id' => $c['insurer_id'], 'amount' => $c['amount'], 'status' => 'draft', 'outlet_id' => $inv->outlet_id, 'is_active' => true]);
                $n++;
            }
        }

        return back()->with('status', "$n klaim dibuat (draft).");
    }

    private function unclaimed()
    {
        $claimed = DB::table('e_claims')->pluck('invoice_number')->unique();

        return DB::table('invoices')->where('coverage_total', '>', 0)->where('status', '!=', 'void')->whereNotIn('number', $claimed)->get();
    }
}
