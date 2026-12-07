<?php

namespace App\Modules\Organization\Http;

use App\Models\Tariff;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Spec Role Manajemen 8 & 10: Operasional mengubah tarif (jadi pengajuan), Finance menyetujui. Tidak ada yang menyetujui pengajuannya sendiri. */
class TariffController extends Controller
{
    public function index()
    {
        return view('organization::tariffs', [
            'tariffs' => Tariff::orderBy('category')->orderBy('name')->get(),
            'changes' => DB::table('tariff_changes')->where('status', 'pending')->orderBy('created_at')->get(),
            'users' => DB::table('users')->pluck('name', 'id'),
        ]);
    }

    private function propose(?Tariff $tariff, array $data): void
    {
        abort_unless(auth()->user()->can('tariffs.manage'), 403);
        $id = (string) Str::uuid();
        DB::table('tariff_changes')->insert(['id' => $id, 'tariff_id' => $tariff?->id, 'type' => $tariff ? 'update' : 'create', 'data' => json_encode($data),
            'status' => 'pending', 'requested_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'user_id' => auth()->id(), 'entity' => 'tariff_changes', 'entity_id' => $id, 'action' => 'requested',
            'changes' => json_encode(['tariff' => $tariff?->code ?? $data['code'] ?? null] + $data), 'created_at' => now()]);
    }

    public function store(Request $request)
    {
        $this->propose(null, $request->validate([
            'code' => 'required|alpha_dash|max:30|unique:tariffs,code', 'name' => 'required|string|max:150',
            'category' => 'required|in:konsultasi,tindakan,keperawatan,layanan_tambahan,lainnya', 'price' => 'required|numeric|min:0',
        ]));

        return back()->with('status', 'Tarif baru diajukan, menunggu persetujuan Finance.');
    }

    /** Tarif tidak dihapus: nonaktifkan atau ubah harga (riwayat di audit_logs). */
    public function update(Request $request, Tariff $tariff)
    {
        $this->propose($tariff, $request->validate(['price' => 'required|numeric|min:0', 'is_active' => 'required|boolean']));

        return back()->with('status', 'Perubahan tarif diajukan, menunggu persetujuan Finance.');
    }

    public function decide(Request $request, string $id)
    {
        abort_unless(auth()->user()->can('tariffs.approve'), 403);
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:300']);
        $c = DB::table('tariff_changes')->where('id', $id)->where('status', 'pending')->first();
        abort_unless($c, 409, 'Pengajuan sudah diputuskan.');
        if ((int) $c->requested_by === auth()->id()) {
            return back()->withErrors(['decision' => 'Anda tidak dapat menyetujui pengajuan Anda sendiri.']);
        }
        if ($d['decision'] === 'reject' && trim((string) ($d['reason'] ?? '')) === '') {
            return back()->withErrors(['reason' => 'Isi alasan penolakan.']);
        }
        DB::transaction(function () use ($c, $d) {
            if ($d['decision'] === 'approve') {
                $data = json_decode($c->data, true);
                $c->type === 'create' ? Tariff::create($data + ['is_active' => true]) : Tariff::findOrFail($c->tariff_id)->update($data);
            }
            DB::table('tariff_changes')->where('id', $c->id)->update(['status' => $d['decision'] === 'approve' ? 'approved' : 'rejected', 'decided_by' => auth()->id(), 'decided_at' => now(),
                'reject_reason' => $d['reason'] ?? null, 'updated_at' => now()]);
        });

        return back()->with('status', $d['decision'] === 'approve' ? 'Perubahan tarif disetujui.' : 'Perubahan tarif ditolak.');
    }
}
