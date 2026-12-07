<?php

namespace App\Core\Reporting;

use App\Core\Finance\FinanceReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec Dashboard Owner (C36): angka dihitung saat halaman dibuka dari data yang sudah tersinkron ke cloud.
 * Bagian keuangan (laba, kas & piutang, fee, selisih kas) hanya dihitung bila $finance = true.
 */
class OwnerDashboard
{
    public const CASH_DIFF_LIMIT = 50000;

    public const LICENSE_DAYS = 30;

    public function __construct(public Carbon $from, public Carbon $to, public ?string $outletId, public bool $finance) {}

    /** Periode dari filter: hari | minggu | bulan (default) | bebas. Mengembalikan [from, to, label] atau pesan error. */
    public static function period(array $q): array
    {
        $now = now();
        $p = $q['periode'] ?? 'bulan';
        if ($p === 'bebas') {
            try {
                $from = Carbon::parse($q['dari'] ?? '')->startOfDay();
                $to = Carbon::parse($q['sampai'] ?? '')->endOfDay();
            } catch (\Throwable) {
                return ['error' => 'Isi tanggal awal dan tanggal akhir.'];
            }
            if ($to->lt($from)) {
                return ['error' => 'Tanggal akhir harus sama atau setelah tanggal awal.'];
            }
            if ($from->diffInDays($to) > 366) {
                return ['error' => 'Pilih rentang paling lama 1 tahun.'];
            }

            return [$from, $to, $from->translatedFormat('d M Y').' – '.$to->translatedFormat('d M Y')];
        }

        return match ($p) {
            'hari' => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'Hari ini'],
            'minggu' => [$now->copy()->startOfWeek(), $now->copy()->endOfDay(), 'Minggu ini'],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay(), 'Bulan ini'],
        };
    }

    /**
     * Periode pembanding: rentang sama panjang tepat sebelumnya. Bulan ini 1–7 Des → 1–7 Nov; Minggu ini → minggu lalu (hari yang sama);
     * Hari ini → kemarin; tanggal bebas n hari → n hari sebelumnya.
     */
    public static function previous(Carbon $from, Carbon $to, string $periode): array
    {
        return match ($periode) {
            'bulan' => [$from->copy()->subMonthNoOverflow(), $to->copy()->subMonthNoOverflow()],
            'minggu' => [$from->copy()->subWeek(), $to->copy()->subWeek()],
            'hari' => [$from->copy()->subDay(), $to->copy()->subDay()],
            default => (function () use ($from, $to) {
                $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;

                return [$from->copy()->subDays($days), $to->copy()->subDays($days)];
            })(),
        };
    }

    public function outlets()
    {
        return DB::table('outlets')->when($this->outletId, fn ($q) => $q->where('id', $this->outletId))->orderBy('name')->get(['id', 'name', 'classification', 'last_seen_at']);
    }

    /** Omzet = Σ total tagihan non-void (bagian pasien + penjamin, lunas atau belum) + penjualan apotek (POS) yang tidak di-void. */
    public function revenueByOutlet(Carbon $from, Carbon $to): array
    {
        $inv = DB::table('invoices')->where('status', '!=', 'void')->whereBetween('created_at', [$from, $to])
            ->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))->groupBy('outlet_id')->selectRaw('outlet_id, sum(total) s, count(*) n')->get()->keyBy('outlet_id');
        $pos = Schema::hasTable('pos_sales') ? DB::table('pos_sales')->where('status', '!=', 'void')->whereBetween('created_at', [$from, $to])
            ->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))->groupBy('outlet_id')->selectRaw('outlet_id, sum(total) s, count(*) n')->get()->keyBy('outlet_id') : collect();
        $out = [];
        foreach ($inv->keys()->merge($pos->keys())->unique() as $id) {
            $out[$id] = ['amount' => (float) ($inv[$id]->s ?? 0) + (float) ($pos[$id]->s ?? 0), 'transactions' => (int) ($inv[$id]->n ?? 0) + (int) ($pos[$id]->n ?? 0)];
        }

        return $out;
    }

    /** Kunjungan klinik (non-batal); pasien baru = kunjungan pertama pasien di outlet itu. */
    public function visitsByOutlet(Carbon $from, Carbon $to): array
    {
        $rows = DB::table('visits')->where('status', '!=', 'cancelled')->whereBetween('visit_date', [$from->toDateString(), $to->toDateString()])
            ->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))->get(['id', 'outlet_id', 'patient_id', 'visit_date', 'created_at']);
        $out = [];
        foreach ($rows->groupBy('outlet_id') as $oid => $vs) {
            $earlier = DB::table('visits')->where('outlet_id', $oid)->where('status', '!=', 'cancelled')->where('visit_date', '<', $from->toDateString())
                ->whereIn('patient_id', $vs->pluck('patient_id')->unique())->distinct()->pluck('patient_id')->flip();
            $seen = [];
            $new = 0;
            foreach ($vs->sortBy(fn ($v) => $v->visit_date.' '.$v->created_at) as $v) {
                if (! isset($earlier[$v->patient_id]) && ! isset($seen[$v->patient_id])) {
                    $new++;
                }
                $seen[$v->patient_id] = true;
            }
            $out[$oid] = ['total' => $vs->count(), 'new' => $new, 'old' => $vs->count() - $new];
        }

        return $out;
    }

    public function collected(Carbon $from, Carbon $to): float
    {
        return (float) DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->whereBetween('payments.paid_at', [$from, $to])
            ->when(Schema::hasColumn('payments', 'status'), fn ($q) => $q->where(fn ($w) => $w->whereNull('payments.status')->orWhere('payments.status', '!=', 'voided')))
            ->when($this->outletId, fn ($q) => $q->where('invoices.outlet_id', $this->outletId))->sum('payments.amount');
    }

    /** Belum dibayar penjamin: bagian penjamin tagihan periode ini dikurangi klaim yang sudah Dibayar. */
    public function insurerUnpaid(): float
    {
        $inv = DB::table('invoices')->where('status', '!=', 'void')->whereBetween('created_at', [$this->from, $this->to])->where('coverage_total', '>', 0)
            ->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))->get(['number', 'coverage_total']);
        $paid = Schema::hasTable('e_claims') ? (float) DB::table('e_claims')->where('status', 'paid')->whereIn('invoice_number', $inv->pluck('number'))->sum('amount') : 0;

        return max(0, (float) $inv->sum('coverage_total') - $paid);
    }

    public function profit(Carbon $from, Carbon $to): ?float
    {
        return $this->outletId ? null : (float) (FinanceReport::statements($from->toDateString(), $to->toDateString())['net_income'] ?? 0);
    }

    public function clinicIds(): array
    {
        return $this->outlets()->where('classification', '!=', 'apotek')->pluck('id')->all();
    }

    /** Ringkasan angka utama (C) untuk satu periode. */
    public function totals(Carbon $from, Carbon $to): array
    {
        $rev = $this->revenueByOutlet($from, $to);
        $vis = $this->visitsByOutlet($from, $to);
        $clinics = $this->clinicIds();
        $clinicRev = collect($rev)->only($clinics)->sum('amount');
        $clinicVis = collect($vis)->only($clinics);
        $t = [
            'revenue' => (float) collect($rev)->sum('amount'),
            'visits' => (int) $clinicVis->sum('total'), 'visits_new' => (int) $clinicVis->sum('new'), 'visits_old' => (int) $clinicVis->sum('old'),
        ];
        $t['avg'] = $t['visits'] > 0 ? $clinicRev / $t['visits'] : 0.0;
        if ($this->finance) {
            $t['profit'] = $this->profit($from, $to);
            $t['collected'] = $this->collected($from, $to);
        }

        return $t;
    }

    /** "Naik 12% dari periode lalu" / "Turun 5% …" / "Sama dengan periode lalu" / "Periode lalu belum ada data". */
    public static function compare(?float $now, ?float $before): array
    {
        if ($now === null) {
            return ['text' => '', 'dir' => null, 'pct' => null];
        }
        if (! $before) {
            return ['text' => 'Periode lalu belum ada data', 'dir' => null, 'pct' => null];
        }
        $pct = (int) round(($now - $before) / abs($before) * 100);

        return $pct === 0 ? ['text' => 'Sama dengan periode lalu', 'dir' => 0, 'pct' => 0]
            : ['text' => ($pct > 0 ? 'Naik ' : 'Turun ').abs($pct).'% dari periode lalu', 'dir' => $pct > 0 ? 1 : -1, 'pct' => $pct];
    }

    /** Batas outlet dianggap belum sinkron (PT-5), dalam jam. */
    /** Outlet aktif yang data terakhirnya lebih lama dari batas (dipakai juga oleh Keuangan, bagian 18). */
    public static function staleOutlets()
    {
        return \Illuminate\Support\Facades\DB::table('outlets')->where('status', 'active')->orderBy('name')->get()
            ->filter(fn ($o) => self::lastData($o->last_seen_at)['stale'])->values();
    }

    public static function staleHours(): int
    {
        return (int) config('erp.owner_dashboard.stale_hours', 24);
    }

    public static function lastData(?string $at): array
    {
        if (! $at) {
            return ['text' => 'Belum pernah sinkron', 'stale' => true];
        }
        $t = Carbon::parse($at)->timezone(config('app.timezone'));
        if ($t->lt(now()->subHours(self::staleHours()))) {
            return ['text' => 'Belum sinkron sejak '.$t->translatedFormat('j M H.i'), 'stale' => true];
        }

        return ['text' => ($t->isToday() ? 'Hari ini ' : ($t->isYesterday() ? 'Kemarin ' : $t->translatedFormat('j M').' ')).$t->format('H.i'), 'stale' => false];
    }

    /** B Perlu perhatian. Selisih kas hanya untuk role keuangan. */
    public function alerts(bool $showSatusehat = true): array
    {
        $out = [];
        $names = DB::table('outlets')->pluck('name', 'id');
        if ($this->finance && Schema::hasTable('cashier_shifts')) {
            foreach (DB::table('cashier_shifts')->whereNotNull('closed_at')->whereBetween('closed_at', [$this->from, $this->to])->whereRaw('abs(difference) > ?', [self::CASH_DIFF_LIMIT])
                ->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))->orderByDesc('closed_at')->get() as $s) {
                $cashier = DB::table('users')->where('id', $s->cashier_id)->value('name');
                $out[] = ['type' => 'cash', 'text' => 'Selisih kas Rp'.number_format(abs((float) $s->difference), 0, ',', '.').' di '.($names[$s->outlet_id] ?? 'outlet').', shift '.Carbon::parse($s->opened_at)->translatedFormat('j M').($cashier ? " ($cashier)" : ''), 'url' => route('finance.index')];
            }
        }
        if ($showSatusehat && Schema::hasTable('satusehat_submissions')) {
            foreach (DB::table('satusehat_submissions')->whereIn('status', ['FAILED', 'NEEDS_ATTENTION'])->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))
                ->groupBy('outlet_id')->selectRaw('outlet_id, count(*) n')->get() as $r) {
                $out[] = ['type' => 'satusehat', 'text' => $r->n.' kiriman SATUSEHAT gagal di '.($names[$r->outlet_id] ?? 'outlet'), 'url' => route('satusehat.index', ['status' => 'FAILED'])];
            }
        }
        // Izin outlet, STR, SIP (C28): belum ada datanya di kode (PT-4), jadi peringatan ini belum bisa muncul.
        return $out;
    }

    /** E Penjamin: kunjungan klinik per jenis penjamin. */
    public function payers(): array
    {
        $rows = DB::table('visits')->where('status', '!=', 'cancelled')->whereBetween('visit_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->whereIn('outlet_id', $this->clinicIds())->groupBy('payer_type')->selectRaw('payer_type, count(*) n')->pluck('n', 'payer_type');
        $g = ['Umum' => (int) ($rows['umum'] ?? 0), 'BPJS' => (int) ($rows['bpjs'] ?? 0)];
        $g['Asuransi & korporasi'] = (int) $rows->except(['umum', 'bpjs'])->sum();
        $total = array_sum($g);

        return collect($g)->map(fn ($n, $l) => ['label' => $l, 'count' => $n, 'pct' => $total ? (int) round($n / $total * 100) : 0])->values()->all();
    }

    private function items(string $op, array $scopes)
    {
        return DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')->where('invoices.status', '!=', 'void')
            ->whereBetween('invoices.created_at', [$this->from, $this->to])->when($this->outletId, fn ($q) => $q->where('invoices.outlet_id', $this->outletId))
            ->whereIn('invoice_items.scope', $scopes)->where('invoice_items.amount', '>', 0);
    }

    /** E Layanan: 3 layanan dengan omzet terbesar. */
    public function topServices(): array
    {
        return $this->items('sum', ['konsultasi', 'tindakan', 'keperawatan', 'layanan', 'layanan_tambahan', 'kamar'])
            ->groupBy('invoice_items.description')->selectRaw('invoice_items.description d, sum(invoice_items.amount) s')->orderByDesc('s')->limit(3)->get()
            ->map(fn ($r) => ['label' => $r->d, 'value' => (float) $r->s])->all();
    }

    /** E Obat: 3 obat terlaris (jumlah terjual: resep di tagihan + penjualan apotek). */
    public function topDrugs(): array
    {
        $qty = [];
        foreach ($this->items('sum', ['obat'])->groupBy('invoice_items.description')->selectRaw('invoice_items.description d, sum(invoice_items.qty) q')->get() as $r) {
            $name = trim(preg_replace('/^(Obat:\s*|Racikan:\s*)/i', '', preg_replace('/\s*\(.*\)$/', '', $r->d)));
            $qty[$name] = ($qty[$name] ?? 0) + (float) $r->q;
        }
        if (Schema::hasTable('pos_sales')) {
            foreach (DB::table('pos_sales')->where('status', '!=', 'void')->whereBetween('created_at', [$this->from, $this->to])->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))->pluck('items') as $json) {
                foreach ((array) json_decode((string) $json, true) as $it) {
                    if (! empty($it['name'])) {
                        $qty[$it['name']] = ($qty[$it['name']] ?? 0) + (float) ($it['qty'] ?? 0);
                    }
                }
            }
        }
        arsort($qty);

        return collect(array_slice($qty, 0, 3, true))->map(fn ($q, $n) => ['label' => $n, 'value' => $q])->values()->all();
    }

    /** E Fee: total fee periode ini dan % dari omzet klinik. */
    public function fees(float $clinicRevenue): array
    {
        $sum = Schema::hasTable('e_doctor_fees') ? (float) DB::table('e_doctor_fees')->whereBetween('created_at', [$this->from, $this->to])
            ->when($this->outletId, fn ($q) => $q->where('outlet_id', $this->outletId))->sum('amount') : 0.0;

        return ['total' => $sum, 'pct' => $clinicRevenue > 0 ? round($sum / $clinicRevenue * 100, 1) : 0];
    }
}
