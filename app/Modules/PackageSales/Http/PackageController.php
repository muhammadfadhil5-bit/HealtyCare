<?php

namespace App\Modules\PackageSales\Http;

use App\Core\Outlet\CurrentOutlet;
use App\Models\Entity;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class PackageController extends Controller
{
    public function index()
    {
        return view('packagesales::index', [
            'sales' => Entity::for('package_sales')->newQuery()->latest()->limit(100)->get(),
            'packages' => Entity::for('packages')->newQuery()->where('is_active', true)->orderBy('name')->get(),
            'patients' => Patient::where('is_active', true)->orderBy('name')->limit(300)->get(),
        ]);
    }

    public function sell(Request $request)
    {
        $d = $request->validate(['patient_id' => 'required|exists:patients,id', 'package_id' => 'required|string', 'charge' => 'nullable|boolean']);
        $pkg = Entity::for('packages')->newQuery()->findOrFail($d['package_id']);
        if (! \App\Core\Integration\IntegrationService::packageSellable($pkg)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['package_id' => \App\Core\Integration\IntegrationService::PACKAGE_NOT_APPROVED]);
        }

        // Biaya paket masuk ke tagihan terbuka pasien hari ini
        $invoice = null;
        if ($request->boolean('charge')) {
            $invoice = \App\Models\Invoice::where('status', 'open')->whereHas('visit', fn ($q) => $q->where('patient_id', $d['patient_id']))->latest()->first();
            abort_unless($invoice, 422, 'Pasien belum punya tagihan terbuka. Daftarkan kunjungan atau hilangkan centang "tagih sekarang".');
            \App\Core\Billing\BillingService::addItem($invoice, null, 'Paket: '.$pkg->name, 1, (float) $pkg->price, 'layanan', $pkg->code);
        }

        Entity::for('package_sales')->newQuery()->create([
            'outlet_id' => CurrentOutlet::id(), 'patient_id' => $d['patient_id'], 'package_id' => $pkg->id, 'sold_at' => today()->toDateString(),
            'sessions_total' => $pkg->sessions, 'sessions_used' => 0, 'status' => 'aktif', 'is_active' => true,
            'expires_on' => $pkg->valid_days ? today()->addDays((int) $pkg->valid_days)->toDateString() : null,
        ]);

        return back()->with('status', 'Paket dijual. Tambahkan biaya paket di tagihan kasir.');
    }

    public function useSession(string $id)
    {
        DB::transaction(function () use ($id) {
            $s = Entity::for('package_sales')->newQuery()->findOrFail($id);
            abort_unless($s->status === 'aktif', 409, 'Paket tidak aktif.');
            abort_if($s->expires_on && $s->expires_on < today()->toDateString(), 409, 'Paket sudah kedaluwarsa.');
            $used = (int) $s->sessions_used + 1;
            $s->update(['sessions_used' => $used, 'status' => $used >= (int) $s->sessions_total ? 'habis' : 'aktif']);
        });

        return back()->with('status', 'Sesi dipakai.');
    }
}
