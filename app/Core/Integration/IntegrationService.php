<?php

namespace App\Core\Integration;

use App\Core\Finance\AutoJournal;
use App\Core\Finance\Closing;
use App\Core\Finance\FinanceOps;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Spec Integrasi Antar Departemen: fee disahkan Finance, paket, aset GA, tutup buku menunggu sinkron, rekonsiliasi. */
class IntegrationService
{
    public const FEE_VIA_PAYSLIP = 'Fee nakes dibayarkan melalui slip gaji.';

    public const PACKAGE_NOT_APPROVED = 'Paket ini belum disetujui Finance dan belum dapat dijual.';

    public const STALE_HOURS = 24; // PT-8 [asumsi]

    private static function fail(string $key, string $msg): never
    {
        throw ValidationException::withMessages([$key => $msg]);
    }

    // ---------- §5.3 Fee nakes: Finance mengesahkan rekap sebelum masuk slip ----------

    /** Fee belum dibayar s.d. akhir periode yang belum masuk slip. */
    public static function feesUpTo(string $period)
    {
        $end = Carbon::parse($period.'-01')->endOfMonth();

        return Entity::for('doctor_fees')->newQuery()->where('status', 'unpaid')->whereNull('payslip_id')->where('created_at', '<=', $end)->get();
    }

    public static function verifyFees(string $period, User $by): int
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $period), 422, 'Periode harus YYYY-MM.');
        $fees = self::feesUpTo($period);
        DB::table('fee_verifications')->insert(['period' => $period, 'fee_ids' => json_encode($fees->pluck('id')->map(fn ($v) => (string) $v)->all()), 'count' => $fees->count(),
            'total' => round((float) $fees->sum('amount'), 2), 'verified_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
        FinanceOps::audit('fee_verifications', $period, 'verified', ['count' => $fees->count()]);

        return $fees->count();
    }

    /** Id fee yang sudah disahkan Finance (hanya ini yang boleh masuk slip). */
    public static function verifiedFeeIds(): array
    {
        if (! Schema::hasTable('fee_verifications')) {
            return [];
        }

        return DB::table('fee_verifications')->pluck('fee_ids')->flatMap(fn ($j) => json_decode((string) $j, true) ?: [])->unique()->values()->all();
    }

    // ---------- §5.6 Harga paket ----------

    public static function packageSellable($pkg): bool
    {
        return in_array($pkg->approval_status ?? 'approved', ['approved', null], true);
    }

    public static function decidePackage(string $id, bool $approve, ?string $reason, User $by): void
    {
        $p = Entity::for('packages')->newQuery()->findOrFail($id);
        abort_unless($p->approval_status === 'pending', 409, 'Paket tidak menunggu persetujuan.');
        if (! $approve && blank($reason)) {
            self::fail('reason', 'Isi alasan penolakan.');
        }
        $p->update(['approval_status' => $approve ? 'approved' : 'rejected', 'reject_reason' => $approve ? null : $reason]);
        FinanceOps::audit('packages', (string) $p->id, $approve ? 'price_approved' : 'price_rejected', ['price' => $p->price, 'reason' => $reason]);
    }

    // ---------- §5.5 Barang GA menjadi aset tetap ----------

    public static function proposeAsset(string $id, array $d): void
    {
        $a = Entity::for('ga_assets')->newQuery()->findOrFail($id);
        abort_if(in_array($a->asset_status, ['proposed', 'confirmed'], true), 409, 'Barang ini sudah diusulkan / sudah menjadi aset tetap.');
        $cost = null;
        if (! empty($d['po_id'])) {
            $cost = (float) DB::table('e_purchase_orders')->where('id', $d['po_id'])->value('total') ?: null;
        }
        $a->update(['asset_status' => 'proposed', 'location' => $d['location'], 'pic' => $d['pic'], 'po_id' => $d['po_id'] ?? null, 'cost' => $cost, 'asset_reject_reason' => null]);
    }

    public static function confirmAsset(string $id, float $cost, int $life, User $by): string
    {
        $a = Entity::for('ga_assets')->newQuery()->findOrFail($id);
        abort_unless($a->asset_status === 'proposed', 409, 'Barang tidak menunggu konfirmasi Finance.');
        abort_if($cost <= 0 || $life <= 0, 422, 'Isi harga perolehan dan umur ekonomis.');

        return DB::transaction(function () use ($a, $cost, $life, $by) {
            $fa = Entity::for('fixed_assets')->newQuery()->create(['code' => 'FA-'.$a->code, 'name' => $a->name, 'purchase_date' => today()->toDateString(), 'cost' => $cost,
                'life_months' => $life, 'ga_asset_id' => (string) $a->id, 'is_active' => true]);
            $a->update(['asset_status' => 'confirmed', 'cost' => $cost, 'life_months' => $life, 'fixed_asset_id' => (string) $fa->id]);
            FinanceOps::audit('ga_assets', (string) $a->id, 'asset_confirmed', ['cost' => $cost, 'life' => $life]);

            return (string) $fa->id;
        });
    }

    public static function rejectAsset(string $id, string $reason): void
    {
        $a = Entity::for('ga_assets')->newQuery()->findOrFail($id);
        abort_unless($a->asset_status === 'proposed', 409, 'Barang tidak menunggu konfirmasi Finance.');
        $a->update(['asset_status' => 'rejected', 'asset_reject_reason' => $reason]);
    }

    // ---------- §8 Data terlambat & tutup buku ----------

    /** Push dari outlet: catat terakhir sinkron per jenis data dan "data lengkap sampai" bila antrean outlet kosong. */
    public static function recordPush(Outlet $o, array $entities, ?int $pending): void
    {
        if (! Schema::hasColumn('outlets', 'outbox_pending')) {
            return;
        }
        $now = now();
        $o->forceFill(['last_push_at' => $now, 'outbox_pending' => $pending ?? 0] + (($pending ?? 0) === 0 ? ['complete_until' => $now] : []))->save();
        foreach (array_unique($entities) as $e) {
            DB::table('outlet_sync_status')->updateOrInsert(['outlet_id' => $o->id, 'entity' => $e], ['last_at' => $now]);
        }
    }

    /** Outlet aktif yang belum sinkron setelah akhir periode atau antreannya belum kosong. */
    public static function syncBlockers(string $period)
    {
        $end = Carbon::parse($period.'-01')->endOfMonth();

        return Outlet::where('status', 'active')->where('created_at', '<=', $end)->orderBy('name')->get()
            ->filter(fn ($o) => ! $o->complete_until || Carbon::parse($o->complete_until)->lte($end) || (int) $o->outbox_pending > 0)->values();
    }

    /** "Data lengkap sampai" per outlet (Dashboard Owner & BI). */
    public static function completeness()
    {
        return Outlet::where('status', 'active')->orderBy('name')->get()->map(fn ($o) => ['name' => $o->name, 'until' => $o->complete_until ? Carbon::parse($o->complete_until) : null,
            'stale' => ! $o->last_seen_at || Carbon::parse($o->last_seen_at)->lt(now()->subHours(self::STALE_HOURS))]);
    }

    /** K4: data untuk periode tertutup disimpan tanpa jurnal dan dicatat sebagai pengecualian. */
    public static function closedPeriodException(string $no, string $date, string $desc, array $payload, ?string $outletId): void
    {
        $outlet = $outletId ? (DB::table('outlets')->where('id', $outletId)->value('name') ?? 'outlet') : 'kantor pusat';
        $tgl = Carbon::parse($date)->translatedFormat('j F Y');
        DB::table('period_exceptions')->insertOrIgnore(['journal_no' => $no, 'period' => substr($date, 0, 7), 'date' => $date, 'outlet_id' => $outletId,
            'message' => "Data {$desc} dari {$outlet} tanggal {$tgl} masuk ke periode yang sudah ditutup. Perlu ditinjau Finance.", 'payload' => json_encode($payload), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Setelah periode dibuka ulang: pengecualian dijurnal ke tanggal aslinya. */
    public static function postExceptions(string $period): int
    {
        $n = 0;
        foreach (DB::table('period_exceptions')->where('period', $period)->where('status', 'open')->get() as $e) {
            $p = json_decode($e->payload, true);
            if (! AutoJournal::has($e->journal_no)) {
                AutoJournal::post($e->journal_no, $p['date'], $p['desc'], $p['debit'], $p['credit'], (float) $p['amount'], $p['outlet_id'] ?? null, $p['extra'] ?? []);
            }
            DB::table('period_exceptions')->where('id', $e->id)->update(['status' => 'posted', 'updated_at' => now()]);
            $n++;
        }

        return $n;
    }

    // ---------- §6 Rekonsiliasi ----------

    public const RECON = [
        'R1' => 'Setoran kasir vs mutasi kas & bank', 'R2' => 'Pembayaran outlet vs pendapatan di jurnal', 'R3' => 'Slip dibayar vs jurnal gaji',
        'R4' => 'Fee dibayar vs komponen fee di slip', 'R5' => 'PO diterima vs hutang baru', 'R6' => 'Retur supplier vs potongan hutang',
        'R7' => 'Nilai persediaan vs saldo Persediaan (1301)', 'R8' => 'Aset GA dikonfirmasi vs aset tetap',
    ];

    private static function put(string $period, string $code, string $scope, string $label, float $a, float $b, bool $reportOnly = false): void
    {
        $diff = round($a - $b, 2);
        $row = DB::table('reconciliation_items')->where(['period' => $period, 'code' => $code, 'scope' => $scope])->first();
        $vals = ['label' => $label, 'a' => round($a, 2), 'b' => round($b, 2), 'diff' => $diff, 'report_only' => $reportOnly, 'updated_at' => now()];
        if ($row && round((float) $row->diff, 2) !== $diff) {
            $vals['note'] = null; // angka berubah: keterangan lama tidak berlaku
        }
        $row ? DB::table('reconciliation_items')->where('id', $row->id)->update($vals)
            : DB::table('reconciliation_items')->insert($vals + ['period' => $period, 'code' => $code, 'scope' => $scope, 'created_at' => now()]);
    }

    /** Hitung R1–R8 untuk satu periode (harian lewat jadwal, dan saat tutup buku). */
    public static function reconcile(string $period): void
    {
        $from = Carbon::parse($period.'-01')->startOfMonth();
        $to = $from->copy()->endOfMonth();
        [$f, $t] = [$from->toDateString(), $to->toDateString()];
        $names = DB::table('outlets')->pluck('name', 'id');

        // R1: per outlet per hari — setoran kasir vs uang yang dicatat Finance diterima di bank.
        if (Schema::hasColumn('cash_deposits', 'bank_amount')) {
            foreach (DB::table('cash_deposits')->whereBetween('business_date', [$f, $t])->whereNotNull('bank_amount')
                ->selectRaw('outlet_id, business_date, sum(actual) a, sum(bank_amount) b')->groupBy('outlet_id', 'business_date')->get() as $r) {
                $day = substr((string) $r->business_date, 0, 10);
                self::put($period, 'R1', "{$r->outlet_id}|$day", ($names[$r->outlet_id] ?? 'Outlet').' · '.$day, (float) $r->a, (float) $r->b);
            }
        }
        // R2: pembayaran tagihan per outlet vs pendapatan jurnal PAY- per outlet.
        if (Schema::hasTable('payments')) {
            $pay = DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->whereBetween('payments.paid_at', [$from, $to])
                ->where(fn ($w) => $w->whereNull('payments.kind')->orWhere('payments.kind', 'payment'))->where('payments.method', '!=', 'deposit')
                ->selectRaw('invoices.outlet_id, sum(payments.amount) s')->groupBy('invoices.outlet_id')->pluck('s', 'outlet_id');
            $jr = DB::table('e_journals')->where('journal_no', 'like', 'PAY-%')->whereBetween('date', [$f, $t])->where('journal_no', 'not like', 'PAY-'.$period.'-%')
                ->selectRaw('outlet_id, sum(amount) s')->groupBy('outlet_id')->pluck('s', 'outlet_id');
            foreach ($pay->keys()->merge($jr->keys())->filter()->unique() as $o) {
                self::put($period, 'R2', (string) $o, $names[$o] ?? 'Outlet', (float) ($pay[$o] ?? 0), (float) ($jr[$o] ?? 0));
            }
        }
        // R3 & R4: slip dibayar.
        if (Schema::hasTable('e_payslips')) {
            $slips = DB::table('e_payslips')->where('period', $period)->where('status', 'dibayar');
            $net = (float) (clone $slips)->sum('net');
            $jNet = (float) DB::table('e_journals')->where('journal_no', 'like', "PAY-$period-%-NET")->sum('amount');
            self::put($period, 'R3', '', 'Netto slip dibayar vs jurnal gaji (sekali per slip)', $net, $jNet);
            $feeSlip = (float) (clone $slips)->sum('fee_total');
            $feePaid = (float) DB::table('e_doctor_fees')->where('status', 'paid')->whereIn('payslip_id', (clone $slips)->pluck('id'))->sum('amount');
            self::put($period, 'R4', '', 'Fee dibayar vs komponen fee di slip', $feePaid, $feeSlip);
        }
        // R5: PO diterima vs hutang baru.
        if (Schema::hasTable('payables')) {
            $po = (float) DB::table('e_purchase_orders')->where('status', 'received')->whereBetween('received_at', [$f, $t.' 23:59:59'])->sum('total');
            $ap = (float) DB::table('payables')->whereNotNull('po_id')->whereBetween('invoice_date', [$f, $t.' 23:59:59'])->selectRaw('sum(amount + coalesce(returned_amount, 0)) s')->value('s');
            self::put($period, 'R5', '', 'Total PO diterima vs hutang baru', $po, $ap);
        }
        // R6: retur supplier dikonfirmasi vs potongan hutang/piutang supplier.
        if (Schema::hasTable('supplier_returns')) {
            $r = DB::table('supplier_returns')->where('status', 'dikonfirmasi')->whereBetween('updated_at', [$from, $to]);
            self::put($period, 'R6', '', 'Retur supplier dikonfirmasi vs potongan hutang', (float) (clone $r)->selectRaw('sum(qty * unit_price) s')->value('s'),
                (float) (clone $r)->selectRaw('sum(payable_cut + credit_amount) s')->value('s'));
        }
        // R7: cukup dilaporkan (PT-6, cash basis).
        $value = \App\Core\Inventory\WarehouseService::inventoryValue();
        $price = DB::table('e_items')->pluck('price_buy', 'id');
        foreach (DB::table('stock_movements')->whereNotNull('outlet_id')->selectRaw('item_id, sum(qty) q')->groupBy('item_id')->get() as $m) {
            $value += (float) $m->q * (float) ($price[$m->item_id] ?? 0);
        }
        $coa = AutoJournal::ensureCoa();
        $acc = (float) DB::table('e_journals')->where('debit_account_id', $coa['1301'])->where('date', '<=', $t)->sum('amount')
            - (float) DB::table('e_journals')->where('credit_account_id', $coa['1301'])->where('date', '<=', $t)->sum('amount');
        self::put($period, 'R7', '', 'Nilai persediaan pusat + outlet (HPP) vs saldo 1301 — dilaporkan saja', $value, $acc, true);
        // R8: aset dari GA.
        if (Schema::hasColumn('e_ga_assets', 'asset_status')) {
            self::put($period, 'R8', '', 'Jumlah aset GA dikonfirmasi vs aset tetap dari GA', (float) DB::table('e_ga_assets')->where('asset_status', 'confirmed')->count(),
                (float) DB::table('e_fixed_assets')->whereNotNull('ga_asset_id')->count());
        }
    }

    public static function unexplained(string $period): int
    {
        return DB::table('reconciliation_items')->where('period', $period)->where('report_only', false)->where('diff', '!=', 0)->whereNull('note')->count();
    }

    public static function noteItem(int $id, string $note, User $by): void
    {
        DB::table('reconciliation_items')->where('id', $id)->update(['note' => $note, 'noted_by' => $by->id, 'updated_at' => now()]);
    }

    /** §8.4 + §6: syarat keras sebelum tutup buku. */
    public static function assertCanClose(string $period): void
    {
        $blockers = self::syncBlockers($period);
        if ($blockers->isNotEmpty()) {
            self::fail('period', 'Periode '.Closing::monthName($period).' belum bisa ditutup. Outlet berikut belum sinkron: '.$blockers->pluck('name')->implode(', ').'.');
        }
        self::reconcile($period);
        $n = self::unexplained($period);
        if ($n > 0) {
            self::fail('period', "Masih ada $n selisih rekonsiliasi tanpa keterangan.");
        }
    }
}
