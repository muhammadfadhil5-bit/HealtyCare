<?php

namespace App\Core\Integration;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Spec Integrasi Antar Departemen §5.1, §7: catatan serah terima antar departemen.
 * Baris dibentuk dari dokumen aslinya (idempotent) dan statusnya mengikuti dokumen itu; baris tidak pernah dihapus.
 */
class Handoffs
{
    public const STATUS = ['menunggu' => 'Menunggu', 'diproses' => 'Diproses', 'ditolak' => 'Ditolak', 'selesai' => 'Selesai'];

    /** Batas waktu per jenis, dalam hari kerja (PT-7 [asumsi]). */
    public const SLA = ['H5' => 2, 'H9' => 2, 'H11' => 3, 'H14' => 1, 'H15' => 5, 'H16' => 3, 'H17' => 3, 'H19' => 1, 'H21' => 5];

    public static function addWorkdays(Carbon $from, int $days): Carbon
    {
        $d = $from->copy();
        while ($days > 0) {
            $d->addDay();
            if (! $d->isWeekend()) {
                $days--;
            }
        }

        return $d;
    }

    private static function url(string $route, array $p = []): ?string
    {
        return Route::has($route) ? route($route, $p, false) : null;
    }

    /** Buat/perbarui satu serah terima. Status 'menunggu' tidak menimpa status akhir yang sudah tercatat kecuali dokumen dibuka lagi. */
    public static function put(string $type, string $refType, string $refId, array $d): void
    {
        $now = now();
        $row = DB::table('handoffs')->where(['type' => $type, 'ref_type' => $refType, 'ref_id' => $refId])->first();
        $status = $d['status'] ?? 'menunggu';
        if (! $row) {
            $created = isset($d['since']) ? Carbon::parse($d['since']) : $now;
            DB::table('handoffs')->insert([
                'id' => (string) Str::uuid(), 'type' => $type, 'ref_type' => $refType, 'ref_id' => $refId, 'title' => $d['title'],
                'from_dept' => $d['from'] ?? null, 'from_role' => $d['from_role'] ?? null, 'to_dept' => $d['to'] ?? null, 'to_role' => $d['to_role'],
                'to_outlet_id' => $d['outlet_id'] ?? null, 'url' => $d['url'] ?? null, 'amount' => $d['amount'] ?? null,
                'due_at' => $d['due'] ?? (isset(self::SLA[$type]) ? self::addWorkdays($created, self::SLA[$type]) : null),
                'status' => $status, 'done_at' => in_array($status, ['selesai', 'ditolak'], true) ? $now : null, 'created_at' => $created, 'updated_at' => $now,
            ]);

            return;
        }
        if ($row->status !== $status || (string) $row->title !== $d['title']) {
            DB::table('handoffs')->where('id', $row->id)->update(['status' => $status, 'title' => $d['title'], 'amount' => $d['amount'] ?? $row->amount,
                'done_at' => in_array($status, ['selesai', 'ditolak'], true) ? $now : null, 'updated_at' => $now]
                + (isset($d['due']) ? ['due_at' => $d['due']] : []));
        }
    }

    /** Dokumen yang tadinya menunggu tapi sudah tidak ada di daftar menunggu → selesai / ditolak sesuai dokumennya. */
    private static function settle(string $type, array $openIds, callable $resolve): void
    {
        $q = DB::table('handoffs')->where('type', $type)->whereIn('status', ['menunggu', 'diproses']);
        foreach ($q->whereNotIn('ref_id', $openIds ?: ['-'])->get() as $h) {
            DB::table('handoffs')->where('id', $h->id)->update(['status' => $resolve($h->ref_id), 'done_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Bentuk / perbarui semua serah terima dari dokumen asal. */
    public static function refresh(): void
    {
        if (! Schema::hasTable('handoffs') || config('erp.mode') !== 'cloud') {
            return;
        }
        $has = fn ($t) => Schema::hasTable($t);

        // H5: payroll periode menunggu Finance.
        if ($has('e_payslips')) {
            $open = DB::table('e_payslips')->where('status', 'menunggu')->selectRaw('period, min(updated_at) as since, count(*) as n, sum(net) as total')->groupBy('period')->get();
            foreach ($open as $p) {
                self::put('H5', 'payroll', $p->period, ['title' => "Payroll {$p->period} ({$p->n} slip)", 'from' => 'SDM', 'from_role' => 'hr', 'to' => 'Finance', 'to_role' => 'finance', 'amount' => $p->total, 'since' => $p->since, 'url' => self::url('payroll.finance')]);
            }
            self::settle('H5', $open->pluck('period')->all(), fn ($period) => DB::table('e_payslips')->where('period', $period)->whereIn('status', ['disetujui', 'dibayar'])->exists() ? 'selesai' : 'ditolak');
        }

        // H7: hutang dari penerimaan PO — menunggu sampai lunas, batas = jatuh tempo.
        if ($has('payables')) {
            foreach (DB::table('payables')->whereNotNull('po_id')->get() as $p) {
                $lunas = (float) $p->paid_amount + 0.001 >= (float) $p->amount;
                self::put('H7', 'payable', $p->id, ['title' => "Hutang {$p->supplier_name} · {$p->number}", 'from' => 'Gudang Pusat', 'from_role' => 'warehouse', 'to' => 'Finance', 'to_role' => 'finance',
                    'amount' => $p->amount, 'due' => $p->due_date ? Carbon::parse($p->due_date)->endOfDay() : null, 'since' => $p->created_at, 'status' => $lunas ? 'selesai' : 'menunggu', 'url' => self::url('finance.payables')]);
            }
        }

        // H9: PO menunggu persetujuan (per tahap).
        if ($has('e_purchase_orders')) {
            $open = [];
            foreach (DB::table('e_purchase_orders')->whereIn('status', ['pending_finance', 'pending_owner'])->get() as $po) {
                $stage = $po->status === 'pending_finance' ? 'finance' : 'owner';
                $open[] = $ref = $po->id.':'.$stage;
                self::put('H9', 'po', $ref, ['title' => "Persetujuan PO {$po->po_no}", 'from' => 'Purchasing', 'from_role' => 'purchasing', 'to' => $stage === 'finance' ? 'Finance' : 'Owner', 'to_role' => $stage,
                    'amount' => $po->total, 'since' => $po->updated_at, 'url' => self::url('procurement.po.show', [$po->id])]);
            }
            self::settle('H9', $open, function ($ref) {
                $po = DB::table('e_purchase_orders')->where('id', strtok($ref, ':'))->first();

                return $po && in_array($po->status, ['draft', 'cancelled'], true) ? 'ditolak' : 'selesai';
            });
        }

        // H10/H11: permintaan pembelian ke Purchasing; H12: status PO untuk GA.
        if ($has('purchase_requests')) {
            $open = [];
            foreach (DB::table('purchase_requests')->where('status', 'diajukan')->get() as $r) {
                $type = $r->source === 'ga' ? 'H11' : 'H10';
                $open[$type][] = $r->id;
                self::put($type, 'purchase_request', $r->id, ['title' => "Permintaan pembelian {$r->number}", 'from' => $r->source === 'ga' ? 'GA' : 'Gudang Pusat', 'from_role' => $r->source === 'ga' ? 'ga' : 'warehouse',
                    'to' => 'Purchasing', 'to_role' => 'purchasing', 'since' => $r->created_at, 'url' => self::url('procurement.pr.index')]);
            }
            foreach (['H10', 'H11'] as $type) {
                self::settle($type, $open[$type] ?? [], fn ($id) => DB::table('purchase_requests')->where('id', $id)->value('status') === 'ditolak' ? 'ditolak' : 'selesai');
            }
            foreach (DB::table('purchase_requests')->where('source', 'ga')->whereNotNull('po_id')->get() as $r) {
                $st = DB::table('e_purchase_orders')->where('id', $r->po_id)->value('status');
                if ($st) {
                    self::put('H12', 'pr_po_status', $r->id.':'.$st, ['title' => "Status PO untuk {$r->number}: ".(\App\Core\Procurement\ProcurementService::STATUS[$st] ?? $st), 'from' => 'Purchasing', 'from_role' => 'purchasing',
                        'to' => 'GA', 'to_role' => 'ga', 'status' => 'selesai', 'url' => self::url('procurement.pr.mine')]);
                }
            }
        }

        // H14: permintaan outlet ke Gudang Pusat.
        if ($has('e_stock_requests')) {
            $open = [];
            foreach (DB::table('e_stock_requests')->where('status', 'requested')->get() as $q) {
                $open[] = $q->id;
                self::put('H14', 'stock_request', $q->id, ['title' => 'Permintaan barang '.(DB::table('outlets')->where('id', $q->outlet_id)->value('name') ?? 'outlet'), 'from' => 'Outlet', 'from_role' => 'pharmacist',
                    'to' => 'Gudang Pusat', 'to_role' => 'warehouse', 'since' => $q->created_at, 'url' => self::url('warehouse.requests')]);
            }
            self::settle('H14', $open, fn ($id) => DB::table('e_stock_requests')->where('id', $id)->value('status') === 'rejected' ? 'ditolak' : 'selesai');
        }

        // H15: barang GA diusulkan menjadi aset tetap.
        if ($has('e_ga_assets') && Schema::hasColumn('e_ga_assets', 'asset_status')) {
            $open = [];
            foreach (DB::table('e_ga_assets')->where('asset_status', 'proposed')->get() as $a) {
                $open[] = $a->id;
                self::put('H15', 'ga_asset', $a->id, ['title' => "Aset tetap usulan GA: {$a->name}", 'from' => 'GA', 'from_role' => 'ga', 'to' => 'Finance', 'to_role' => 'finance', 'amount' => $a->cost, 'since' => $a->updated_at, 'url' => self::url('finance.assets')]);
            }
            self::settle('H15', $open, fn ($id) => DB::table('e_ga_assets')->where('id', $id)->value('asset_status') === 'rejected' ? 'ditolak' : 'selesai');
        }

        // H16: perubahan tarif menunggu Finance.
        if ($has('tariff_changes')) {
            $open = [];
            foreach (DB::table('tariff_changes')->where('status', 'pending')->get() as $c) {
                $open[] = $c->id;
                $name = json_decode((string) $c->data, true)['name'] ?? 'tarif';
                self::put('H16', 'tariff_change', $c->id, ['title' => "Perubahan tarif: $name", 'from' => 'Operasional', 'from_role' => 'operations', 'to' => 'Finance', 'to_role' => 'finance', 'since' => $c->created_at, 'url' => self::url('billing.tariffs')]);
            }
            self::settle('H16', $open, fn ($id) => DB::table('tariff_changes')->where('id', $id)->value('status') === 'approved' ? 'selesai' : 'ditolak');
        }

        // H17: harga paket menunggu Finance.
        if ($has('e_packages') && Schema::hasColumn('e_packages', 'approval_status')) {
            $open = [];
            foreach (DB::table('e_packages')->where('approval_status', 'pending')->get() as $p) {
                $open[] = $p->id;
                self::put('H17', 'package', $p->id, ['title' => "Harga paket {$p->name}", 'from' => 'Marketing', 'from_role' => 'marketing', 'to' => 'Finance', 'to_role' => 'finance', 'amount' => $p->price, 'since' => $p->updated_at, 'url' => self::url('finance.packages')]);
            }
            self::settle('H17', $open, fn ($id) => DB::table('e_packages')->where('id', $id)->value('approval_status') === 'approved' ? 'selesai' : 'ditolak');
        }

        // H19: akun dari SDM menunggu aktivasi (manajemen → IT, staf outlet → Admin Outlet outletnya).
        $open = [];
        foreach (User::where('pending_activation', true)->orWhereNotNull('pending_role')->get() as $u) {
            $open[] = (string) $u->id;
            $role = $u->pending_role ?: $u->role;
            $staff = in_array($role, config('rbac.outlet_staff_roles', []), true);
            self::put('H19', 'user', (string) $u->id, ['title' => "Aktivasi akun {$u->name} (".(config("rbac.labels.$role") ?? $role).')', 'from' => 'SDM', 'from_role' => 'hr',
                'to' => $staff ? 'Admin Outlet' : 'IT', 'to_role' => $staff ? 'outlet_admin' : 'it', 'outlet_id' => $staff ? $u->outlet_id : null, 'since' => $u->updated_at, 'url' => self::url('users.index')]);
        }
        self::settle('H19', $open, fn () => 'selesai');

        // H21: pemusnahan menunggu Owner.
        if ($has('disposals')) {
            $open = [];
            foreach (DB::table('disposals')->where('status', 'pending')->get() as $d) {
                $open[] = $d->id;
                self::put('H21', 'disposal', $d->id, ['title' => "Pemusnahan {$d->number}", 'from' => 'Gudang Pusat', 'from_role' => 'warehouse', 'to' => 'Owner', 'to_role' => 'owner', 'amount' => $d->value, 'since' => $d->created_at, 'url' => self::url('warehouse.disposals')]);
            }
            self::settle('H21', $open, fn ($id) => DB::table('disposals')->where('id', $id)->value('status') === 'rejected' ? 'ditolak' : 'selesai');
        }
    }

    /** Tugas Saya: semua serah terima menunggu untuk role user ini, yang lewat batas di atas. */
    public static function forUser(User $u)
    {
        if (! Schema::hasTable('handoffs')) {
            return collect();
        }
        $q = DB::table('handoffs')->whereIn('status', ['menunggu', 'diproses'])->where('to_role', $u->role);
        if ($u->role === 'outlet_admin') {
            $q->where('to_outlet_id', $u->outlet_id);
        }

        return $q->get()->map(fn ($h) => tap($h, fn ($h) => $h->overdue = $h->due_at && $h->due_at < now()))
            ->sortBy([fn ($a, $b) => $b->overdue <=> $a->overdue, fn ($a, $b) => strcmp((string) $a->due_at, (string) $b->due_at)])->values();
    }
}
