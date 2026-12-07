<?php

namespace App\Core\Finance;

use App\Models\Entity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Jurnal otomatis (dasar kas, Spec Keuangan bagian 6). Dipanggil langsung setelah batch sinkron diterima cloud,
 * tombol "Jalankan sekarang" hanya mengulang. Idempoten lewat journal_no unik per sumber.
 * Reversal/void = jurnal balik (debit-kredit ditukar), tidak ada yang dihapus.
 * Jurnal bertanggal di bulan yang sudah ditutup dipindah ke tanggal 1 bulan berjalan (bagian 14).
 */
class AutoJournal
{
    public const COA = [
        '1101' => ['Kas', 'asset'], '1102' => ['Bank', 'asset'], '1201' => ['Piutang Penjamin', 'asset'], '1301' => ['Persediaan Obat', 'asset'], '1590' => ['Akumulasi Penyusutan', 'asset'],
        '2101' => ['Utang Usaha', 'liability'], '2102' => ['Utang PPh 21', 'liability'], '2103' => ['Utang BPJS', 'liability'], '2201' => ['Titipan Deposit Pasien', 'liability'], '3101' => ['Modal', 'equity'],
        '4101' => ['Pendapatan Layanan Klinik', 'revenue'], '4201' => ['Pendapatan Penjualan Apotek', 'revenue'], '4901' => ['Pendapatan Lain-lain', 'revenue'],
        '5100' => ['HPP Obat', 'expense'], '5200' => ['Beban Gaji', 'expense'], '5210' => ['Beban BPJS Perusahaan', 'expense'], '5300' => ['Beban Fee Dokter', 'expense'], '5800' => ['Beban Penyusutan', 'expense'], '5900' => ['Beban Operasional Lainnya', 'expense'],
        '5910' => ['Beban Selisih Kas', 'expense'], '5920' => ['Beban Piutang Tak Tertagih', 'expense'], '5940' => ['Beban Persediaan', 'expense'],
    ];

    private static ?array $coaCache = null;

    /** @return array<string,string> kode akun => id */
    public static function ensureCoa(): array
    {
        if (self::$coaCache && DB::table('e_accounts')->where('id', reset(self::$coaCache))->exists()) {
            return self::$coaCache;
        }
        $map = [];
        foreach (self::COA as $code => [$name, $type]) {
            $acc = Entity::for('accounts')->newQuery()->where('code', $code)->first()
                ?? Entity::for('accounts')->newQuery()->create(['code' => $code, 'name' => $name, 'type' => $type, 'is_active' => true]);
            $map[$code] = $acc->id;
        }

        return self::$coaCache = $map;
    }

    public static function run(): array
    {
        $coa = self::ensureCoa();
        $n = ['payments' => 0, 'pos' => 0, 'expenses' => 0, 'hpp' => 0, 'payables' => 0];

        DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->select('payments.*', 'invoices.outlet_id as outlet_id')->orderBy('payments.id')
            ->chunk(500, function ($rows) use ($coa, &$n) {
                $existing = self::existing($rows->flatMap(fn ($r) => ['PAY-'.$r->id, 'DEP-IN-'.$r->id, 'DEP-USE-'.$r->id, 'DEP-REF-'.$r->id])->all());
                foreach ($rows as $r) {
                    $amount = (float) $r->amount;
                    $date = substr((string) $r->paid_at, 0, 10);
                    $kind = $r->kind ?? 'payment';
                    [$no, $debit, $credit, $desc] = match (true) {
                        $kind === 'deposit' => ['DEP-IN-'.$r->id, self::cashAccount($r->method), '2201', 'Deposit rawat inap masuk'],
                        $kind === 'deposit_refund' => ['DEP-REF-'.$r->id, $r->method === 'tunai' ? '1101' : null, '2201', 'Kelebihan deposit dikembalikan'],
                        $r->method === 'deposit' => ['DEP-USE-'.$r->id, '2201', '4101', 'Deposit dipakai saat settlement'],
                        default => ['PAY-'.$r->id, self::cashAccount($r->method), '4101', "Pembayaran {$r->method}".($amount < 0 ? ' (reversal)' : '')],
                    };
                    if (! $debit || isset($existing[$no]) || isset($existing['PAY-'.$r->id])) {
                        continue;
                    }
                    self::post($no, $date, $desc, $coa[$debit], $coa[$credit], $amount, $r->outlet_id);
                    $n['payments']++;
                }
            });

        DB::table('pos_sales')->orderBy('id')->chunk(200, function ($rows) use ($coa, &$n) {
            foreach ($rows as $s) {
                foreach (json_decode($s->payments, true) ?: [] as $i => $p) {
                    $date = substr((string) $s->created_at, 0, 10);
                    if (! self::has("POS-{$s->id}-$i")) {
                        self::post("POS-{$s->id}-$i", $date, "Penjualan POS {$s->number}", $coa[self::cashAccount($p['method'] ?? 'tunai')], $coa['4201'], (float) $p['amount'], $s->outlet_id);
                        $n['pos']++;
                    }
                    if ($s->status === 'void' && ! self::has("POSV-{$s->id}-$i")) {
                        self::post("POSV-{$s->id}-$i", $date, "Void POS {$s->number}", $coa[self::cashAccount($p['method'] ?? 'tunai')], $coa['4201'], -(float) $p['amount'], $s->outlet_id);
                        $n['pos']++;
                    }
                }
            }
        });

        foreach (Entity::for('expenses')->newQuery()->get() as $e) {
            if (self::has("EXP-{$e->id}")) {
                continue;
            }
            self::post("EXP-{$e->id}", (string) $e->date, "Biaya: {$e->category}", $e->account_id ?: $coa['5900'], $coa['1101'], (float) $e->amount, $e->outlet_id ?? null);
            $n['expenses']++;
        }

        // J15 HPP: stok keluar ke pasien (resep/POS) dinilai harga beli; pembatalan = jurnal balik.
        $cost = DB::table('e_items')->pluck('price_buy', 'id');
        DB::table('stock_movements')->whereNotNull('outlet_id')->where(fn ($q) => $q->where(fn ($w) => $w->where('qty', '<', 0)->whereIn('type', ['dispense', 'pos_sale']))->orWhere('type', 'void_reversal'))
            ->orderBy('id')->chunk(500, function ($rows) use ($coa, $cost, &$n) {
                $existing = self::existing($rows->map(fn ($r) => 'HPP-'.$r->id)->all());
                foreach ($rows as $m) {
                    $value = round(-(float) $m->qty * (float) ($cost[$m->item_id] ?? 0), 2);
                    if (isset($existing['HPP-'.$m->id]) || $value == 0.0) {
                        continue;
                    }
                    self::post('HPP-'.$m->id, substr((string) $m->created_at, 0, 10), 'HPP obat keluar', $coa['5100'], $coa['1301'], $value, $m->outlet_id);
                    $n['hpp']++;
                }
            });

        // J16 hutang: PO yang sudah diterima gudang pusat.
        foreach (Entity::for('purchase_orders')->newQuery()->where('status', 'received')->where('total', '>', 0)->get() as $po) {
            if (DB::table('payables')->where('po_id', $po->id)->exists()) {
                continue;
            }
            $supplier = Entity::for('suppliers')->newQuery()->find($po->supplier_id);
            $date = substr((string) $po->updated_at, 0, 10);
            $id = (string) \Illuminate\Support\Str::uuid();
            DB::table('payables')->insert(['id' => $id, 'po_id' => $po->id, 'number' => $po->po_no, 'supplier_id' => $po->supplier_id, 'supplier_name' => $supplier?->name,
                'amount' => $po->total, 'invoice_date' => $date, 'due_date' => Carbon::parse($date)->addDays((int) preg_replace('/\D/', '', (string) $supplier?->payment_terms) ?: 30)->toDateString(),
                'created_at' => now(), 'updated_at' => now()]);
            self::post('AP-'.$po->id, $date, "Barang diterima gudang pusat, PO {$po->po_no}", $coa['1301'], $coa['2101'], (float) $po->total);
            $n['payables']++;
        }

        return $n;
    }

    public static function cashAccount(string $method): string
    {
        return match ($method) {
            'tunai' => '1101',
            'bpjs', 'asuransi', 'perusahaan' => '1201',
            default => '1102',
        };
    }

    public static function has(string $no): bool
    {
        return DB::table('e_journals')->where('journal_no', $no)->exists();
    }

    /** Nilai negatif = jurnal balik: debit & kredit ditukar dengan nilai positif. */
    public static function post(string $no, string $date, string $desc, string $debit, string $credit, float $amount, ?string $outletId = null, array $extra = []): void
    {
        if (round($amount, 2) == 0.0) {
            return;
        }
        if ($amount < 0) {
            [$debit, $credit, $amount] = [$credit, $debit, -$amount];
        }
        $original = null;
        if (Closing::isClosed(substr($date, 0, 7))) {
            $original = $date;
            $desc .= ' · Transaksi '.Carbon::parse($date)->translatedFormat('j M').', diterima setelah tutup buku';
            $date = now()->startOfMonth()->toDateString();
        }
        Entity::for('journals')->newQuery()->create(['journal_no' => $no, 'date' => $date, 'description' => $desc, 'debit_account_id' => $debit, 'credit_account_id' => $credit,
            'amount' => round($amount, 2), 'outlet_id' => $outletId, 'is_active' => true, 'status' => 'posted', 'original_date' => $original] + $extra);
    }

    private static function existing(array $nos): array
    {
        return $nos ? DB::table('e_journals')->whereIn('journal_no', $nos)->pluck('journal_no', 'journal_no')->all() : [];
    }

    /** Penyusutan garis lurus untuk satu periode (YYYY-MM). Idempoten per aset per periode. */
    public static function depreciate(string $period): int
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $period), 422, 'Periode harus YYYY-MM.');
        $coa = self::ensureCoa();
        $end = $period.'-28';
        $n = 0;
        foreach (Entity::for('fixed_assets')->newQuery()->where('is_active', true)->get() as $a) {
            if (! $a->life_months || ! $a->purchase_date || substr((string) $a->purchase_date, 0, 7) >= $period) {
                continue;
            }
            $start = new \DateTime(substr((string) $a->purchase_date, 0, 7).'-01');
            $cur = new \DateTime($period.'-01');
            $elapsed = ((int) $cur->format('Y') - (int) $start->format('Y')) * 12 + ((int) $cur->format('n') - (int) $start->format('n'));
            if ($elapsed > (int) $a->life_months || self::has("DEP-$period-{$a->code}")) {
                continue;
            }
            self::post("DEP-$period-{$a->code}", $end, "Penyusutan {$a->name} $period", $coa['5800'], $coa['1590'], round((float) $a->cost / (int) $a->life_months, 2));
            $n++;
        }

        return $n;
    }
}
