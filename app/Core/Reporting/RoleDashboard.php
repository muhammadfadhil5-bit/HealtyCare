<?php

namespace App\Core\Reporting;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/** Spec Role Manajemen 7: isi dashboard per role manajemen baru. Kartu = [judul, angka, keterangan, url]. */
class RoleDashboard
{
    private static function url(string $route, array $p = []): ?string
    {
        return Route::has($route) ? route($route, $p) : null;
    }

    public static function cards(User $u): array
    {
        return match ($u->role) {
            'purchasing' => self::purchasing(),
            'warehouse' => [
                ['Stok di bawah minimum', self::lowStock(), 'Barang gudang pusat di bawah stok minimum.', self::url('warehouse.index')],
                ['Distribusi belum dikirim', DB::table('pharmacy_requests')->where('status', 'requested')->count(), 'Permintaan outlet yang belum dikirim.', self::url('warehouse.index')],
            ],
            'ga' => [
                ['Permintaan pembelian non-medis', DB::table('purchase_requests')->where('requested_by', $u->id)->where('status', 'diajukan')->count(), 'PR Anda yang belum diproses Purchasing.', self::url('procurement.pr.mine')],
                ['Pemeliharaan terbuka', DB::table('e_maintenance_requests')->where('status', '!=', 'selesai')->count(), 'Permintaan perawatan yang belum selesai.', self::url('entity.index', ['entity' => 'maintenance_requests'])],
                ['Aset rusak', DB::table('e_ga_assets')->whereIn('condition', ['rusak_ringan', 'rusak_berat'])->count(), 'Inventaris umum yang perlu ditinjau.', self::url('entity.index', ['entity' => 'ga_assets'])],
            ],
            'it' => [
                ['Akun menunggu aktivasi', User::where('pending_activation', true)->orWhereNotNull('pending_role')->get()->filter(fn ($x) => in_array($x->pending_role ?: $x->role, User::MANAGEMENT_ROLES, true))->count(), 'Akun / perubahan role manajemen dari SDM.', self::url('users.index')],
                ['SATUSEHAT gagal', DB::table('satusehat_submissions')->whereIn('status', ['FAILED', 'NEEDS_ATTENTION'])->count(), 'Pengiriman yang perlu dikirim ulang atau diperbaiki.', self::url('satusehat.index', ['status' => 'FAILED'])],
                ['Outlet offline', OwnerDashboard::staleOutlets()->count(), 'Belum sinkron lebih dari '.OwnerDashboard::staleHours().' jam.', self::url('outlets.index')],
            ],
            'operations' => array_merge(
                [['Perubahan tarif menunggu Finance', DB::table('tariff_changes')->where('status', 'pending')->count(), 'Pengajuan tarif yang belum disetujui.', self::url('billing.tariffs')]],
                DB::table('outlets')->where('status', 'active')->orderBy('name')->get()->map(fn ($o) => [$o->name,
                    DB::table('visits')->where('outlet_id', $o->id)->whereDate('visit_date', today())->count(),
                    'kunjungan hari ini · '.DB::table('visits')->where('outlet_id', $o->id)->where('visit_date', '>=', now()->startOfMonth()->toDateString())->count().' bulan ini', self::url('bi.index')])->all()
            ),
            // Spec HR §6: Dashboard SDM.
            'hr' => self::hr(),
            default => [],
        };
    }

    /** Spec Purchasing §7. */
    private static function purchasing(): array
    {
        $po = DB::table('e_purchase_orders');
        $late = (clone $po)->where('status', 'ordered')->get()->filter(function ($p) {
            $lead = (int) DB::table('e_suppliers')->where('id', $p->supplier_id)->value('lead_time_days');

            return $p->sent_at && \Illuminate\Support\Carbon::parse($p->sent_at)->addDays($lead ?: 14)->lt(today());
        })->count();

        return [
            ['PR menunggu diproses', DB::table('purchase_requests')->where('status', 'diajukan')->count(), 'Permintaan dari Gudang Pusat dan GA.', self::url('procurement.pr.index')],
            ['Draf PO dari saran', (clone $po)->where('status', 'draft')->where('source', 'suggestion')->count(), 'Periksa lalu ajukan atau batalkan.', self::url('procurement.suggest')],
            ['PO menunggu persetujuan', (clone $po)->whereIn('status', ['pending_finance', 'pending_owner'])->count(),
                'Finance: '.(clone $po)->where('status', 'pending_finance')->count().' · Owner: '.(clone $po)->where('status', 'pending_owner')->count(), self::url('procurement.po.index', ['status' => 'pending_finance'])],
            ['PO lewat lead time', $late, 'Dipesan, belum diterima melewati lead time supplier.', self::url('procurement.po.index', ['status' => 'ordered'])],
            ['Retur belum dikonfirmasi', DB::table('supplier_returns')->where('status', '!=', 'dikonfirmasi')->count(), 'Retur ke supplier yang masih berjalan.', self::url('procurement.returns')],
            ['Kontrak habis ≤ 30 hari', DB::table('e_supplier_prices')->whereBetween('valid_to', [today()->toDateString(), today()->addDays(30)->toDateString()])->count(), 'Perpanjang kontrak harga supplier.', self::url('entity.index', ['entity' => 'supplier_prices'])],
        ];
    }

    private static function hr(): array
    {
        \App\Core\Hr\HrService::sendLicenseReminders();
        $period = now()->format('Y-m');
        $slips = DB::table('e_payslips')->where('period', $period)->get();
        $payroll = $slips->isEmpty() ? 'Belum dihitung' : collect(['draf' => 'Draf', 'menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'dibayar' => 'Dibayar'])
            ->map(fn ($l, $k) => ($n = $slips->filter(fn ($s) => ($s->status ?: 'draf') === $k)->count()) ? "$l $n" : null)->filter()->implode(' · ');
        $licenses = \App\Core\Hr\HrService::expiringLicenses(90);
        $expired = $licenses->filter(fn ($l) => (string) $l->expires_on < today()->toDateString())->count();

        return [
            ['Cuti & lembur menunggu SDM', DB::table('e_leaves')->where('status', 'menunggu_hr')->count() + DB::table('overtimes')->where('status', 'menunggu_hr')->count(), 'Sudah disetujui atasan, menunggu keputusan SDM.', self::url('payroll.leaves')],
            ['STR/SIP & izin habis ≤ 90 hari', $licenses->count(), $expired ? "$expired sudah habis: ".$licenses->filter(fn ($l) => (string) $l->expires_on < today()->toDateString())->map(fn ($l) => strtoupper((string) $l->kind).' '.$l->number)->implode(', ') : $licenses->map(fn ($l) => strtoupper((string) $l->kind).' '.$l->number.' ('.$l->expires_on.')')->take(3)->implode(', '), self::url('entity.index', ['entity' => 'licenses']), $expired > 0],
            ['Kontrak habis ≤ 30 hari', DB::table('e_employees')->whereNotNull('contract_end')->whereBetween('contract_end', [today()->toDateString(), today()->addDays(30)->toDateString()])->count(), 'Perlu diperpanjang atau diakhiri.', self::url('payroll.contracts')],
            ['Payroll '.$period, $slips->count(), $payroll, self::url('payroll.index')],
            ['Belum absen hari ini', \App\Modules\HrPayroll\Http\PayrollController::absentToday()->count(), 'Pegawai aktif dengan akun yang belum absen masuk.', self::url('payroll.attendance')],
        ];
    }

    private static function lowStock(): int
    {
        $stock = DB::table('stock_movements')->whereNull('outlet_id')->groupBy('item_id')->selectRaw('item_id, sum(qty) q')->pluck('q', 'item_id');

        return DB::table('e_items')->where('min_stock', '>', 0)->get(['id', 'min_stock'])->filter(fn ($i) => (float) ($stock[$i->id] ?? 0) < (float) $i->min_stock)->count();
    }
}
