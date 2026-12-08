<?php

namespace Tests\Feature;

use App\Core\Finance\AutoJournal;
use App\Core\Finance\FinanceReport;
use App\Models\Entity;
use App\Models\Outlet;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spec Keuangan (C12–C16, C27), skenario KU01–KU16. */
class FinanceSpecTest extends TestCase
{
    use RefreshDatabase;

    private string $k1;
    private string $k2;
    private string $ap;
    private int $seq = 0;
    private array $coa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        config(['erp.mode' => 'cloud']);
        $this->travelTo(Carbon::parse('2026-12-07 10:00'));
        foreach (['e_journals', 'receivables', 'cash_deposits', 'payables', 'finance_approvals'] as $t) {
            DB::table($t)->delete();
        }
        $mk = fn ($code, $name, $cls) => tap((string) Str::uuid(), fn ($id) => DB::table('outlets')->insert(['id' => $id, 'code' => $code, 'name' => $name, 'classification' => $cls,
            'services' => '[]', 'status' => 'active', 'last_seen_at' => now(), 'sync_key_hash' => Outlet::hashToken("key-$code"), 'created_at' => now(), 'updated_at' => now()]));
        $this->k1 = $mk('K1', 'Klinik 1', 'pratama');
        $this->k2 = $mk('K2', 'Klinik 2', 'pratama');
        $this->ap = $mk('AP', 'Apotek', 'apotek');
        $this->coa = AutoJournal::ensureCoa();
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->firstOrFail();
    }

    private function invoice(?string $outlet = null): string
    {
        $outlet ??= $this->k1;
        $patient = (string) Str::uuid();
        DB::table('patients')->insert(['id' => $patient, 'outlet_id' => $outlet, 'mrn' => 'RM-F'.(++$this->seq), 'name' => 'Pasien', 'birth_date' => '1990-01-01', 'sex' => 'L', 'created_at' => now(), 'updated_at' => now()]);
        $visit = (string) Str::uuid();
        DB::table('visits')->insert(['id' => $visit, 'outlet_id' => $outlet, 'patient_id' => $patient, 'visit_date' => today(), 'poli' => 'umum', 'queue_no' => ++$this->seq, 'payer_type' => 'umum', 'status' => 'done', 'created_at' => now(), 'updated_at' => now()]);
        $id = (string) Str::uuid();
        DB::table('invoices')->insert(['id' => $id, 'outlet_id' => $outlet, 'visit_id' => $visit, 'number' => 'INV-F'.(++$this->seq), 'total' => 0, 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function payment(string $invoice, string $method, float $amount, string $kind = 'payment', string $at = '2026-12-07 09:00'): array
    {
        $row = ['id' => (string) Str::uuid(), 'invoice_id' => $invoice, 'method' => $method, 'amount' => $amount, 'kind' => $kind, 'cashier_id' => $this->user('cashier')->id,
            'paid_at' => $at, 'status' => 'accepted', 'version' => 1, 'created_at' => $at, 'updated_at' => $at];
        DB::table('payments')->insert($row);

        return $row;
    }

    private function journal(string $no): object
    {
        return DB::table('e_journals')->where('journal_no', $no)->first() ?? $this->fail("Jurnal $no tidak ada");
    }

    private function assertEntry(string $no, string $debit, string $credit, float $amount): object
    {
        $j = $this->journal($no);
        $this->assertSame([$this->coa[$debit], $this->coa[$credit], $amount], [$j->debit_account_id, $j->credit_account_id, (float) $j->amount]);

        return $j;
    }

    private function cashDeposit(float $actual): string
    {
        $id = (string) Str::uuid();
        DB::table('cash_deposits')->insert(['id' => $id, 'outlet_id' => $this->k1, 'cashier_id' => $this->user('cashier')->id, 'business_date' => '2026-12-06', 'expected' => $actual, 'actual' => $actual,
            'finance_status' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function receivable(float $amount): string
    {
        $id = (string) Str::uuid();
        DB::table('receivables')->insert(['id' => $id, 'outlet_id' => $this->k1, 'invoice_id' => $this->invoice(), 'payer_label' => 'BPJS', 'amount' => $amount, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function approveLatest(): void
    {
        $id = DB::table('finance_approvals')->where('status', 'pending')->latest('created_at')->value('id');
        $this->actingAs($this->user('owner'))->post(route('finance.approvals.decide', $id), ['decision' => 'approve'])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_ku01_payment_journaled_on_sync_without_button(): void
    {
        $invoice = $this->invoice();
        $p = ['id' => (string) Str::uuid(), 'invoice_id' => $invoice, 'method' => 'tunai', 'amount' => 225500, 'kind' => 'payment', 'cashier_id' => $this->user('cashier')->id, 'paid_at' => '2026-12-07 09:00:00', 'version' => 1];
        $this->postJson('/api/sync/push', ['records' => [['entity' => 'payments', 'entity_id' => $p['id'], 'version' => 1, 'payload' => $p]]], ['X-Outlet-Key' => 'key-K1'])->assertOk();
        $j = $this->assertEntry('PAY-'.$p['id'], '1101', '4101', 225500.0);
        $this->assertSame($this->k1, $j->outlet_id);
    }

    public function test_ku02_bpjs_receivable_then_paid(): void
    {
        $p = $this->payment($this->invoice(), 'bpjs', 185500);
        AutoJournal::run();
        $this->assertEntry('PAY-'.$p['id'], '1201', '4101', 185500.0);
        $r = $this->receivable(185500);
        $this->actingAs($this->user('finance'))->post(route('finance.receivables.pay', $r), ['amount' => 185500, 'date' => '2026-12-07'])->assertSessionHasNoErrors();
        $this->assertSame('paid', DB::table('receivables')->where('id', $r)->value('status'));
        $j = DB::table('e_journals')->where('journal_no', 'like', 'AR-PAY-%')->first();
        $this->assertSame([$this->coa['1102'], $this->coa['1201'], 185500.0], [$j->debit_account_id, $j->credit_account_id, (float) $j->amount]);
        $this->actingAs($this->user('finance'))->get(route('finance.receivables'))->assertSee('Lunas');
        $this->actingAs($this->user('finance'))->post(route('finance.receivables.pay', $r), ['amount' => 1000, 'date' => '2026-12-07'])->assertSessionHasErrors(['amount' => 'Pelunasan melebihi sisa piutang Rp0.']);
    }

    public function test_ku03_partial_rejection_written_off(): void
    {
        $r = $this->receivable(185500);
        $fin = $this->user('finance');
        $this->actingAs($fin)->post(route('finance.receivables.pay', $r), ['amount' => 150500, 'date' => '2026-12-07']);
        $this->actingAs($fin)->post(route('finance.receivables.writeoff', $r), ['amount' => 35000, 'reason' => 'Ditolak verifikator'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('e_journals')->where('journal_no', 'like', 'AR-WO-%')->count());
        $this->approveLatest();
        $j = DB::table('e_journals')->where('journal_no', 'like', 'AR-WO-%')->first();
        $this->assertSame([$this->coa['5920'], $this->coa['1201'], 35000.0], [$j->debit_account_id, $j->credit_account_id, (float) $j->amount]);
        $this->actingAs($fin)->get(route('finance.receivables'))->assertSee('Dihapusbukukan');
    }

    public function test_ku04_void_reverses_and_keeps_original(): void
    {
        $inv = $this->invoice();
        $p = $this->payment($inv, 'tunai', 225500);
        $v = $this->payment($inv, 'tunai', -225500, 'reversal');
        AutoJournal::run();
        $this->assertEntry('PAY-'.$p['id'], '1101', '4101', 225500.0);
        $this->assertEntry('PAY-'.$v['id'], '4101', '1101', 225500.0);
    }

    public function test_ku05_refund_reduces_cash(): void
    {
        AutoJournal::run(); // pembayaran demo dari seeder
        $before = FinanceReport::accountBalance('1101');
        $inv = $this->invoice();
        $this->payment($inv, 'tunai', 225500);
        $this->payment($inv, 'tunai', -185500, 'refund');
        AutoJournal::run();
        $this->assertSame(40000.0, round(FinanceReport::accountBalance('1101') - $before, 2));
    }

    public function test_ku06_deposit_then_settlement(): void
    {
        $inv = $this->invoice();
        $d = $this->payment($inv, 'tunai', 900000, 'deposit');
        $use = $this->payment($inv, 'deposit', 800000);
        $ref = $this->payment($inv, 'tunai', -100000, 'deposit_refund');
        AutoJournal::run();
        $this->assertEntry('DEP-IN-'.$d['id'], '1101', '2201', 900000.0);
        $this->assertEntry('DEP-USE-'.$use['id'], '2201', '4101', 800000.0);
        $this->assertEntry('DEP-REF-'.$ref['id'], '2201', '1101', 100000.0);
    }

    public function test_ku07_deposit_matches_bank(): void
    {
        $id = $this->cashDeposit(1700000);
        $this->actingAs($this->user('finance'))->post(route('finance.deposits.receive', $id), ['bank_amount' => 1700000])->assertSessionHasNoErrors();
        $this->assertEntry("SET-$id", '1102', '1101', 1700000.0);
        $this->assertSame('received', DB::table('cash_deposits')->where('id', $id)->value('finance_status'));
    }

    public function test_ku08_deposit_difference_over_limit_needs_owner(): void
    {
        $id = $this->cashDeposit(1700000);
        $fin = $this->user('finance');
        $this->actingAs($fin)->post(route('finance.deposits.receive', $id), ['bank_amount' => 1620000])->assertSessionHasErrors(['reason' => 'Ada selisih Rp80.000. Isi alasan selisih.']);
        $this->actingAs($fin)->post(route('finance.deposits.receive', $id), ['bank_amount' => 1620000, 'reason' => 'Uang kurang dihitung'])->assertSessionHasNoErrors();
        $this->assertSame('pending_approval', DB::table('cash_deposits')->where('id', $id)->value('finance_status'));
        $this->assertFalse(AutoJournal::has("SET-$id"));
        $this->approveLatest();
        $this->assertEntry("SET-$id", '1102', '1101', 1620000.0);
        $this->assertEntry("SET-$id-S", '5910', '1101', 80000.0);
    }

    public function test_ku09_bank_reconciliation(): void
    {
        $dep = $this->cashDeposit(1700000);
        $this->actingAs($this->user('finance'))->post(route('finance.deposits.receive', $dep), ['bank_amount' => 1700000]);
        $this->payment($this->invoice(), 'debit', 125500, 'payment', '2026-12-06 11:00');
        AutoJournal::run();
        $csv = "tanggal;keterangan;nominal\n07/12/2026;SETORAN TUNAI;1.700.000\n06/12/2026;EDC;125.500\n07/12/2026;TRANSFER MASUK;999.000\n";
        $this->actingAs($this->user('finance'))->post(route('finance.bank.upload'), ['bank_account' => 'BCA', 'file' => UploadedFile::fake()->createWithContent('mutasi.csv', $csv)])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('bank_statement_lines')->where('status', 'matched')->count());
        $this->assertSame(1, DB::table('bank_statement_lines')->where('status', 'unmatched')->count());
        $this->actingAs($this->user('finance'))->post(route('finance.bank.upload'), ['bank_account' => 'BCA', 'file' => UploadedFile::fake()->createWithContent('x.csv', "abc\n")])
            ->assertSessionHasErrors(['file' => 'Format file tidak dikenali. Gunakan format mutasi BCA: tanggal;keterangan;nominal.']);
    }

    public function test_ku10_payable_over_limit_needs_owner(): void
    {
        $sup = Entity::for('suppliers')->newQuery()->create(['name' => 'PT Farma', 'payment_terms' => '30 hari', 'is_active' => true]);
        foreach ([['PO-1', 15000000], ['PO-2', 8000000]] as [$no, $total]) {
            $po = Entity::for('purchase_orders')->newQuery()->create(['po_no' => $no, 'supplier_id' => $sup->id, 'order_date' => '2026-12-01', 'status' => 'received', 'received_at' => '2026-12-07', 'total' => $total, 'is_active' => true]);
            \App\Core\Procurement\ProcurementService::payableFor($po); // Spec Integrasi K1: hutang dibuat saat penerimaan PO
        }
        AutoJournal::run();
        $this->assertSame(2, DB::table('payables')->count());
        $this->assertSame('2027-01-06', DB::table('payables')->where('number', 'PO-1')->value('due_date'));
        $fin = $this->user('finance');
        $big = DB::table('payables')->where('number', 'PO-1')->first();
        $small = DB::table('payables')->where('number', 'PO-2')->first();
        $this->actingAs($fin)->post(route('finance.payables.pay', $big->id), ['amount' => 15000000, 'date' => '2026-12-07'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('e_journals')->where('journal_no', 'like', 'AP-PAY-%')->count());
        $this->approveLatest();
        $this->actingAs($fin)->post(route('finance.payables.pay', $small->id), ['amount' => 8000000, 'date' => '2026-12-07']);
        $this->assertSame(2, DB::table('e_journals')->where('journal_no', 'like', 'AP-PAY-%')->where('debit_account_id', $this->coa['2101'])->count());
        $this->actingAs($fin)->post(route('finance.payables.pay', $small->id), ['amount' => 1, 'date' => '2026-12-07'])->assertSessionHasErrors(['amount' => 'Pembayaran melebihi sisa hutang Rp0.']);
    }

    public function test_ku11_fee_below_limit(): void
    {
        // Spec Integrasi K2: fee nakes tidak lagi dibayar terpisah; hanya lewat slip gaji.
        Entity::for('doctor_fees')->newQuery()->create(['doctor_id' => '99', 'doctor_name' => 'dr. Andi', 'amount' => 3000000, 'status' => 'unpaid', 'is_active' => true]);
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('finance.fees.pay'));
        $this->actingAs($this->user('finance'))->post('/finance/doctor-fees/pay', ['doctor_id' => '99'])->assertNotFound();
        $this->assertSame('unpaid', DB::table('e_doctor_fees')->where('doctor_id', '99')->value('status'));
        $this->actingAs($this->user('finance'))->get(route('finance.fees'))->assertOk()->assertSee('Fee nakes dibayarkan melalui slip gaji');
    }

    public function test_ku12_profit_per_outlet(): void
    {
        $post = fn ($o, $rev, $exp) => [
            $rev ? AutoJournal::post('T-R-'.Str::uuid(), '2026-12-03', 'Pendapatan', $this->coa['1101'], $this->coa['4101'], $rev, $o) : null,
            AutoJournal::post('T-E-'.Str::uuid(), '2026-12-03', 'Beban', $this->coa['5900'], $this->coa['1101'], $exp, $o),
        ];
        $post($this->k1, 30000000, 20000000);
        $post($this->k2, 20000000, 15000000);
        $post($this->ap, 10000000, 8000000);
        $post(null, 0, 2000000);
        $cols = collect(FinanceReport::profitByOutlet('2026-12-01', '2026-12-07'))->pluck('net_income', 'label');
        $this->assertSame([10000000.0, 5000000.0, 2000000.0, -2000000.0, 15000000.0], [$cols['Klinik 1'], $cols['Klinik 2'], $cols['Apotek'], $cols['Pusat'], $cols['Gabungan']]);
        $this->actingAs($this->user('owner'))->get(route('finance.reports', ['from' => '2026-12-01', 'to' => '2026-12-07']))->assertOk()->assertSee('Laba rugi per outlet')->assertSee('Rp15.000.000')->assertSee('−Rp2.000.000');
    }

    public function test_ku13_no_double_journal(): void
    {
        $invoice = $this->invoice();
        $p = ['id' => (string) Str::uuid(), 'invoice_id' => $invoice, 'method' => 'tunai', 'amount' => 225500, 'kind' => 'payment', 'cashier_id' => $this->user('cashier')->id, 'paid_at' => '2026-12-07 09:00:00', 'version' => 1];
        foreach ([1, 2] as $v) {
            $this->postJson('/api/sync/push', ['records' => [['entity' => 'payments', 'entity_id' => $p['id'], 'version' => $v, 'payload' => ['version' => $v] + $p]]], ['X-Outlet-Key' => 'key-K1'])->assertOk();
        }
        $this->actingAs($this->user('finance'))->post(route('finance.auto'));
        $this->assertSame(1, DB::table('e_journals')->where('journal_no', 'PAY-'.$p['id'])->count());
    }

    /** Spec Integrasi K4 / §8.5: data untuk periode tertutup tidak dijurnal, menjadi pengecualian; setelah dibuka ulang dijurnal ke tanggal asli. */
    public function test_ku14_late_transaction_becomes_exception(): void
    {
        $this->actingAs($this->user('finance'))->post(route('finance.closing.close'), ['period' => '2026-11', 'reason' => 'Akhir bulan'])->assertSessionHasNoErrors();
        $p = $this->payment($this->invoice(), 'tunai', 50000, 'payment', '2026-11-29 15:00');
        AutoJournal::run();
        $this->assertSame(0, DB::table('e_journals')->where('journal_no', 'PAY-'.$p['id'])->count());
        $this->assertStringContainsString('tanggal 29 November 2026 masuk ke periode yang sudah ditutup. Perlu ditinjau Finance.', DB::table('period_exceptions')->value('message'));
        $this->actingAs($this->user('finance'))->get(route('finance.closing'))->assertSee('data-period-exceptions', false);
        $this->actingAs($this->user('owner'))->post(route('finance.closing.reopen'), ['period' => '2026-11', 'reason' => 'Data terlambat'])->assertSessionHasNoErrors();
        $this->assertSame('2026-11-29', substr((string) $this->journal('PAY-'.$p['id'])->date, 0, 10));
    }

    public function test_ku15_correction_after_close(): void
    {
        $fin = $this->user('finance');
        $owner = $this->user('owner');
        $this->actingAs($fin)->post(route('finance.closing.close'), ['period' => '2026-11', 'reason' => 'Akhir bulan']);
        $data = ['date' => '2026-11-15', 'debit_account_id' => $this->coa['5900'], 'credit_account_id' => $this->coa['1101'], 'amount' => 100000, 'description' => 'Koreksi biaya'];
        $this->actingAs($fin)->post(route('finance.journals.store'), $data)->assertSessionHasErrors(['date' => 'Bulan November sudah ditutup. Pilih tanggal di bulan berjalan atau minta Owner membuka ulang.']);
        $this->actingAs($fin)->post(route('finance.closing.reopen'), ['period' => '2026-11', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($owner)->post(route('finance.closing.reopen'), ['period' => '2026-11'])->assertSessionHasErrors(['reason' => 'Isi alasan membuka ulang bulan.']);
        $this->actingAs($owner)->post(route('finance.closing.reopen'), ['period' => '2026-11', 'reason' => 'Koreksi biaya listrik'])->assertSessionHasNoErrors();
        $this->actingAs($fin)->post(route('finance.journals.store'), $data)->assertSessionHasNoErrors();
        $j = DB::table('e_journals')->where('source', 'manual')->first();
        $this->assertSame('pending', $j->status);
        $this->assertSame(0.0, FinanceReport::statements('2026-11-01', '2026-11-30')['expense']);
        $this->approveLatest();
        $this->assertSame(100000.0, FinanceReport::statements('2026-11-01', '2026-11-30')['expense']);
        $this->actingAs($fin)->post(route('finance.journals.store'), ['debit_account_id' => $this->coa['1101'], 'credit_account_id' => $this->coa['1101'], 'amount' => 0, 'date' => '2026-12-07'])
            ->assertSessionHasErrors(['credit_account_id' => 'Akun debit dan kredit tidak boleh sama.', 'amount' => 'Isi nominal lebih dari Rp0.', 'description' => 'Isi keterangan.']);
    }

    public function test_ku16_marketing_forbidden_owner_cannot_input(): void
    {
        $this->actingAs($this->user('marketing'))->get('/finance')->assertForbidden();
        $this->actingAs($this->user('marketing'))->get('/finance/piutang')->assertForbidden();
        $owner = $this->user('owner');
        $this->actingAs($owner)->get('/finance')->assertOk()->assertSee('Rekonsiliasi bank')->assertDontSee('Jalankan ulang');
        $this->actingAs($owner)->post(route('finance.journals.store'), ['date' => '2026-12-07'])->assertForbidden();
        $this->actingAs($this->user('finance'))->post(route('finance.accounts.store'), ['code' => '1101', 'name' => 'X', 'type' => 'asset'])->assertSessionHasErrors(['code' => 'Kode akun 1101 sudah dipakai.']);
        $this->actingAs($this->user('finance'))->post(route('finance.accounts.store'), ['code' => '5930', 'name' => 'Beban Bank', 'type' => 'expense'])->assertSessionHasNoErrors();
        foreach (['finance.index', 'finance.accounts', 'finance.journals', 'finance.deposits', 'finance.bank', 'finance.receivables', 'finance.payables', 'finance.fees', 'finance.reports', 'finance.tax', 'finance.closing', 'finance.approvals'] as $r) {
            $this->actingAs($this->user('finance'))->get(route($r))->assertOk();
        }
        $this->actingAs($this->user('finance'))->get(route('finance.tax.export'))->assertOk()->assertSee('PPN apotek', false);
    }
}
