<?php

namespace App\Modules\Finance\Http;

use App\Core\Finance\AutoJournal;
use App\Core\Finance\Closing;
use App\Core\Finance\FinanceOps;
use App\Core\Finance\FinanceReport;
use App\Core\Reporting\OwnerDashboard;
use App\Models\CashDeposit;
use App\Models\Entity;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Keuangan cloud (Spec Keuangan C12–C16, C27). Finance menginput; Owner melihat dan menyetujui. */
class FinanceController extends Controller
{
    /** Hanya Finance yang menginput transaksi (Owner tidak, bagian 3). */
    private function manage(): void
    {
        abort_if(auth()->user()->role === 'owner' || ! auth()->user()->can('finance.manage'), 403, 'Hanya Finance yang menginput transaksi keuangan.');
    }

    private function owner(): void
    {
        abort_unless(auth()->user()->role === 'owner', 403, 'Hanya Owner yang dapat menyetujui.');
    }

    private function accounts()
    {
        return DB::table('e_accounts')->where('is_active', true)->orderBy('code')->get();
    }

    private function outlets()
    {
        return DB::table('outlets')->orderBy('name')->get(['id', 'name']);
    }

    public function index()
    {
        AutoJournal::ensureCoa();
        $rec = DB::table('receivables')->get();
        $today = today()->toDateString();
        $recOpen = $rec->sum(fn ($r) => max(0, FinanceOps::receivableRemaining($r)));
        $recOverdue = $rec->filter(fn ($r) => $this->dueDate($r) < $today)->sum(fn ($r) => max(0, FinanceOps::receivableRemaining($r)));
        $payDue = DB::table('payables')->where('due_date', '<=', today()->addDays(7)->toDateString())->get()->sum(fn ($p) => max(0, (float) $p->amount - (float) $p->paid_amount));

        return view('finance::index', [
            'cash' => FinanceReport::accountBalance('1101'), 'bank' => FinanceReport::accountBalance('1102'),
            'recOpen' => $recOpen, 'recOverdue' => $recOverdue, 'payDue' => $payDue,
            'depWaiting' => DB::table('cash_deposits')->where('finance_status', 'waiting')->count(),
            'approvals' => DB::table('finance_approvals')->where('status', 'pending')->count(),
            'stale' => OwnerDashboard::staleOutlets(),
        ]);
    }

    // ---- Daftar akun ----
    public function accountsPage()
    {
        return view('finance::accounts', ['rows' => DB::table('e_accounts')->orderBy('code')->get(), 'types' => self::TYPES]);
    }

    public const TYPES = ['asset' => 'Aset (harta)', 'liability' => 'Kewajiban (utang)', 'equity' => 'Ekuitas (modal)', 'revenue' => 'Pendapatan', 'expense' => 'Beban (biaya)'];

    public function storeAccount(Request $request)
    {
        $this->manage();
        $d = $request->validate(['code' => 'required|string|max:10', 'name' => 'required|string|max:100', 'type' => 'required|in:'.implode(',', array_keys(self::TYPES))],
            ['code.required' => 'Isi kode akun.', 'name.required' => 'Isi nama akun.']);
        FinanceOps::addAccount($d);

        return back()->with('status', 'Akun ditambahkan.');
    }

    // ---- Jurnal ----
    public function journals(Request $request)
    {
        $from = $request->query('from', now()->startOfMonth()->toDateString());
        $to = $request->query('to', now()->toDateString());
        $rows = DB::table('e_journals')->whereBetween('date', [$from, $to])
            ->when($request->query('outlet'), fn ($q, $o) => $o === 'pusat' ? $q->whereNull('outlet_id') : $q->where('outlet_id', $o))
            ->when($request->query('account'), fn ($q, $a) => $q->where(fn ($w) => $w->where('debit_account_id', $a)->orWhere('credit_account_id', $a)))
            ->when($request->query('source'), fn ($q, $s) => $q->where('source', $s))
            ->orderByDesc('date')->orderByDesc('created_at')->paginate(50)->withQueryString();

        return view('finance::journals', ['rows' => $rows, 'from' => $from, 'to' => $to, 'accounts' => $this->accounts(), 'names' => DB::table('e_accounts')->pluck('name', 'id'),
            'codes' => DB::table('e_accounts')->pluck('code', 'id'), 'outlets' => $this->outlets(), 'outletNames' => $this->outlets()->pluck('name', 'id')]);
    }

    public function storeJournal(Request $request)
    {
        $this->manage();
        $d = $request->validate(['date' => 'required|date', 'outlet_id' => 'nullable|string', 'debit_account_id' => 'required|string', 'credit_account_id' => 'required|string',
            'amount' => 'nullable|numeric', 'description' => 'nullable|string|max:255'], ['debit_account_id.required' => 'Pilih akun debit.', 'credit_account_id.required' => 'Pilih akun kredit.']);
        FinanceOps::manualJournal($d, auth()->user());

        return back()->with('status', 'Jurnal manual disimpan, menunggu persetujuan Owner.');
    }

    public function autoJournal()
    {
        $n = AutoJournal::run();

        return back()->with('status', 'Jurnal otomatis dijalankan ulang: '.array_sum($n).' jurnal baru.');
    }

    public function depreciate(Request $request)
    {
        $this->manage();
        $n = AutoJournal::depreciate($request->validate(['period' => 'required|string'])['period']);

        return back()->with('status', "$n aset disusutkan.");
    }

    // ---- Setoran kasir ----
    public function deposits()
    {
        return view('finance::deposits', ['rows' => CashDeposit::with('cashier')->orderByRaw("case finance_status when 'waiting' then 0 when 'pending_approval' then 1 else 2 end")
            ->latest('business_date')->limit(100)->get(), 'outletNames' => $this->outlets()->pluck('name', 'id')]);
    }

    public function receiveDeposit(Request $request, CashDeposit $deposit)
    {
        $this->manage();
        $d = $request->validate(['bank_amount' => 'required|numeric|min:0', 'reason' => 'nullable|string|max:300'], ['bank_amount.required' => 'Isi nominal diterima di bank.']);

        return back()->with('status', FinanceOps::receiveDeposit($deposit, (float) $d['bank_amount'], $d['reason'] ?? null, auth()->user()));
    }

    // ---- Rekonsiliasi ----
    public function bank()
    {
        $lines = DB::table('bank_statement_lines')->orderByRaw("case status when 'unmatched' then 0 when 'follow_up' then 1 else 2 end")->orderByDesc('date')->limit(200)->get();
        $cands = [];
        foreach ($lines->where('status', 'unmatched') as $l) {
            $days = (int) config('erp.finance.match_days', 3) + 27;
            $cands[$l->id] = DB::table('e_journals')->where('status', 'posted')->where('is_active', true)
                ->where((float) $l->amount >= 0 ? 'debit_account_id' : 'credit_account_id', AutoJournal::ensureCoa()['1102'])
                ->whereBetween('date', [Carbon::parse($l->date)->subDays($days)->toDateString(), Carbon::parse($l->date)->addDays($days)->toDateString()])
                ->whereNotIn('id', DB::table('bank_statement_lines')->whereNotNull('journal_id')->pluck('journal_id'))->orderBy('date')->limit(30)->get();
        }

        return view('finance::bank', ['lines' => $lines, 'cands' => $cands, 'journals' => DB::table('e_journals')->whereIn('id', $lines->pluck('journal_id')->filter())->get()->keyBy('id'),
            'banks' => DB::table('e_bank_accounts')->orderBy('name')->get()]);
    }

    public function uploadStatement(Request $request)
    {
        $this->manage();
        $request->validate(['file' => 'required|file|max:2048', 'bank_account' => 'required|string|max:100'], ['file.required' => 'Pilih file mutasi.', 'bank_account.required' => 'Pilih rekening.']);
        $r = FinanceOps::uploadStatement((string) file_get_contents($request->file('file')->getRealPath()), $request->input('bank_account'), auth()->user());

        return back()->with('status', "{$r['rows']} baris mutasi diunggah, {$r['matched']} cocok otomatis, ".($r['rows'] - $r['matched']).' belum cocok.');
    }

    public function matchLine(Request $request, string $line)
    {
        $this->manage();
        $d = $request->validate(['journal_id' => 'nullable|string', 'note' => 'nullable|string|max:300']);
        FinanceOps::matchLine($line, $d['journal_id'] ?? null, $d['note'] ?? null);

        return back()->with('status', ($d['journal_id'] ?? null) ? 'Baris mutasi dicocokkan.' : 'Baris ditandai perlu ditindaklanjuti.');
    }

    // ---- Piutang ----
    private function dueDate(object $r): string
    {
        $term = $r->insurer_id ? (int) DB::table('e_insurers')->where('id', $r->insurer_id)->value('term_days') : 0;

        return $r->due_date ?? Carbon::parse($r->created_at)->addDays($term ?: 30)->toDateString();
    }

    public function receivables()
    {
        $today = today();
        $pending = DB::table('finance_approvals')->where('type', 'write_off')->where('status', 'pending')->pluck('ref_id')->flip();
        $rows = DB::table('receivables')->orderByDesc('created_at')->limit(300)->get()->map(function ($r) use ($today, $pending) {
            $r->due = $this->dueDate($r);
            $r->rest = FinanceOps::receivableRemaining($r);
            $late = $today->diffInDays(Carbon::parse($r->due), false) * -1;
            $r->age = $r->rest <= 0 ? '—' : ($late <= 0 ? 'Belum jatuh tempo' : ($late <= 30 ? '1–30 hari' : ($late <= 60 ? '31–60 hari' : ($late <= 90 ? '61–90 hari' : '> 90 hari'))));
            $r->label = match (true) {
                (float) $r->written_off > 0 && $r->rest <= 0.001 => 'Dihapusbukukan',
                $r->rest <= 0.001 => 'Lunas',
                (float) $r->paid_amount > 0 => 'Lunas sebagian',
                (bool) $r->billed => 'Ditagih',
                default => 'Belum ditagih',
            };
            $r->pending = isset($pending[$r->id]);

            return $r;
        });

        return view('finance::receivables', ['rows' => $rows, 'invoices' => DB::table('invoices')->whereIn('id', $rows->pluck('invoice_id'))->pluck('number', 'id')]);
    }

    public function payReceivable(Request $request, string $id)
    {
        $this->manage();
        $d = $request->validate(['amount' => 'required|numeric', 'date' => 'required|date']);
        FinanceOps::payReceivable($id, (float) $d['amount'], $d['date'], auth()->user());

        return back()->with('status', 'Pelunasan piutang dicatat.');
    }

    public function markBilled(string $id)
    {
        $this->manage();
        DB::table('receivables')->where('id', $id)->update(['billed' => true, 'updated_at' => now()]);
        FinanceOps::audit('receivables', $id, 'billed');

        return back()->with('status', 'Piutang ditandai sudah ditagih.');
    }

    public function writeOff(Request $request, string $id)
    {
        $this->manage();
        $d = $request->validate(['amount' => 'required|numeric', 'reason' => 'nullable|string|max:300']);
        FinanceOps::requestWriteOff($id, (float) $d['amount'], $d['reason'] ?? null, auth()->user());

        return back()->with('status', 'Pengajuan hapus buku dikirim ke Owner.');
    }

    // ---- Hutang ----
    public function payables()
    {
        $pending = DB::table('finance_approvals')->where('type', 'payable')->where('status', 'pending')->pluck('ref_id')->flip();

        return view('finance::payables', ['rows' => DB::table('payables')->orderBy('due_date')->get()->map(function ($p) use ($pending) {
            $p->status = FinanceOps::payableStatus($p, isset($pending[$p->id]));
            $p->rest = round((float) $p->amount - (float) $p->paid_amount, 2);

            return $p;
        })]);
    }

    public function payPayable(Request $request, string $id)
    {
        $this->manage();
        $d = $request->validate(['amount' => 'required|numeric', 'date' => 'required|date']);

        return back()->with('status', FinanceOps::payPayable($id, (float) $d['amount'], $d['date'], auth()->user()));
    }

    // ---- Fee ----
    public function fees()
    {
        $rows = DB::table('e_doctor_fees')->where('status', 'unpaid')->whereNull('payslip_id')->groupBy('doctor_id', 'doctor_name')->selectRaw('doctor_id, doctor_name, count(*) n, sum(amount) total')->get();
        $paid = DB::table('e_doctor_fees')->where('status', 'paid')->orderByDesc('updated_at')->limit(30)->get();

        return view('finance::fees', ['rows' => $rows, 'paid' => $paid, 'pending' => DB::table('finance_approvals')->where('type', 'fee')->where('status', 'pending')->pluck('ref_id')->flip()]);
    }

    public function payFees(Request $request)
    {
        $this->manage();

        return back()->with('status', FinanceOps::payFees($request->validate(['doctor_id' => 'required|string'])['doctor_id'], auth()->user()));
    }

    // ---- Laporan ----
    public function reports(Request $request)
    {
        $from = $request->query('from', now()->startOfMonth()->toDateString());
        $to = $request->query('to', now()->toDateString());
        $outlet = $request->query('outlet') ?: null;

        return view('finance::reports', ['r' => FinanceReport::statements($from, $to, $outlet), 'from' => $from, 'to' => $to, 'outlet' => $outlet, 'outlets' => $this->outlets(),
            'byOutlet' => FinanceReport::profitByOutlet($from, $to), 'cash' => FinanceReport::cashFlow($from, $to, $outlet)]);
    }

    // ---- Pajak ----
    private function tax(string $year): array
    {
        $ppn = DB::table('pos_sales')->where('status', '!=', 'void')->whereYear('created_at', $year)->get(['created_at', 'total', 'outlet_id'])
            ->groupBy(fn ($s) => substr((string) $s->created_at, 0, 7))->map(fn ($g) => round($g->sum('total'), 2))->sortKeys();
        $pph21 = DB::table('e_payslips')->where('period', 'like', $year.'%')->get()->map(function ($p) {
            preg_match_all('/PTKP[^)]*\):\s*([\d.]+)/', (string) $p->detail, $m);
            $tax = array_sum(array_map('floatval', $m[1] ?? []));

            return ['period' => $p->period, 'employee' => DB::table('e_employees')->where('id', $p->employee_id)->value('name') ?? $p->employee_id, 'gross' => (float) $p->gross, 'pph21' => (float) $tax];
        });

        return ['ppn' => $ppn, 'pph21' => $pph21];
    }

    public function taxPage(Request $request)
    {
        $year = (string) $request->query('tahun', now()->year);

        return view('finance::tax', ['year' => $year] + $this->tax($year));
    }

    public function taxExport(Request $request)
    {
        $this->manage();
        $year = (string) $request->query('tahun', now()->year);
        FinanceOps::audit('tax', $year, 'exported');

        return response(view('finance::tax-excel', ['year' => $year] + $this->tax($year))->render(), 200, [
            'Content-Type' => 'application/vnd.ms-excel', 'Content-Disposition' => "attachment; filename=\"rekap-pajak-$year.xls\""]);
    }

    // ---- Tutup buku ----
    public function closing()
    {
        $periods = collect(range(0, 11))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'));
        $rows = DB::table('finance_periods')->get()->keyBy('period');

        return view('finance::closing', ['periods' => $periods, 'rows' => $rows, 'warnings' => FinanceOps::closeWarnings(now()->subMonth()->format('Y-m')), 'stale' => OwnerDashboard::staleOutlets()]);
    }

    public function close(Request $request)
    {
        $this->manage();
        $d = $request->validate(['period' => 'required|string', 'reason' => 'nullable|string|max:300']);
        FinanceOps::close($d['period'], $d['reason'] ?? null, auth()->user());

        return back()->with('status', 'Bulan '.Closing::monthName($d['period']).' ditutup.');
    }

    public function reopen(Request $request)
    {
        $this->owner();
        $d = $request->validate(['period' => 'required|string', 'reason' => 'nullable|string|max:300']);
        FinanceOps::reopen($d['period'], $d['reason'] ?? null, auth()->user());

        return back()->with('status', 'Bulan '.Closing::monthName($d['period']).' dibuka ulang.');
    }

    // ---- Persetujuan ----
    public function approvals()
    {
        return view('finance::approvals', [
            'pending' => DB::table('finance_approvals')->where('status', 'pending')->orderBy('created_at')->get(),
            'done' => DB::table('finance_approvals')->where('status', '!=', 'pending')->orderByDesc('decided_at')->limit(30)->get(),
            'users' => DB::table('users')->pluck('name', 'id'),
        ]);
    }

    public function decide(Request $request, string $id)
    {
        $this->owner();
        $d = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:300']);
        FinanceOps::decide($id, $d['decision'] === 'approve', $d['reason'] ?? null, auth()->user());

        return back()->with('status', $d['decision'] === 'approve' ? 'Disetujui.' : 'Ditolak.');
    }
}
