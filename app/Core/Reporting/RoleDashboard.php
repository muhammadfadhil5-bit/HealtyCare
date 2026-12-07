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
            'purchasing' => [
                ['PO menunggu persetujuan', DB::table('e_purchase_orders')->where('status', 'pending_approval')->count(), 'PO di atas batas nominal, menunggu Owner.', self::url('entity.index', ['entity' => 'purchase_orders'])],
                ['PO terlambat diterima', DB::table('e_purchase_orders')->where('status', 'ordered')->where('order_date', '<', today()->subDays(14)->toDateString())->count(), 'Dipesan lebih dari 14 hari dan belum diterima gudang.', self::url('entity.index', ['entity' => 'purchase_orders'])],
            ],
            'warehouse' => [
                ['Stok di bawah minimum', self::lowStock(), 'Barang gudang pusat di bawah stok minimum.', self::url('warehouse.index')],
                ['Distribusi belum dikirim', DB::table('pharmacy_requests')->where('status', 'requested')->count(), 'Permintaan outlet yang belum dikirim.', self::url('warehouse.index')],
            ],
            'ga' => [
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
