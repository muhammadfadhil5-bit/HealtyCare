<?php

namespace App\Core\Finance;

use App\Models\CashDeposit;
use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Aksi Finance & persetujuan Owner (Spec Keuangan FN2–FN14). Semua aksi dicatat ke audit_logs. */
class FinanceOps
{
    public static function rp(float $n): string
    {
        return 'Rp'.number_format(abs($n), 0, ',', '.');
    }

    private static function fail(array $errors): never
    {
        throw ValidationException::withMessages($errors);
    }

    public static function audit(string $entity, string $id, string $action, array $changes = []): void
    {
        DB::table('audit_logs')->insert(['sync_uuid' => (string) Str::uuid(), 'user_id' => auth()->id(), 'entity' => $entity, 'entity_id' => $id, 'action' => $action,
            'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE), 'created_at' => now()]);
    }

    private static function approval(string $type, ?string $ref, string $title, float $amount, array $payload, User $by): string
    {
        $id = (string) Str::uuid();
        DB::table('finance_approvals')->insert(['id' => $id, 'type' => $type, 'ref_id' => $ref, 'title' => $title, 'amount' => $amount, 'payload' => json_encode($payload),
            'requested_by' => $by->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        self::audit('finance_approvals', $id, 'requested', ['type' => $type, 'amount' => $amount]);

        return $id;
    }

    // ---- Akun (FN2) ----
    public static function addAccount(array $d): void
    {
        $code = trim((string) ($d['code'] ?? ''));
        if (DB::table('e_accounts')->where('code', $code)->exists()) {
            self::fail(['code' => "Kode akun $code sudah dipakai."]);
        }
        $acc = Entity::for('accounts')->newQuery()->create(['code' => $code, 'name' => trim($d['name']), 'type' => $d['type'], 'is_active' => true]);
        self::audit('e_accounts', $acc->id, 'created', ['code' => $code]);
    }

    // ---- Jurnal manual (FN3) ----
    public static function manualJournal(array $d, User $by): void
    {
        $e = [];
        if (($d['debit_account_id'] ?? null) && ($d['debit_account_id'] ?? null) === ($d['credit_account_id'] ?? null)) {
            $e['credit_account_id'] = 'Akun debit dan kredit tidak boleh sama.';
        }
        if ((float) ($d['amount'] ?? 0) <= 0) {
            $e['amount'] = 'Isi nominal lebih dari Rp0.';
        }
        if (trim((string) ($d['description'] ?? '')) === '') {
            $e['description'] = 'Isi keterangan.';
        }
        $period = substr((string) $d['date'], 0, 7);
        if (Closing::isClosed($period)) {
            $e['date'] = 'Bulan '.Carbon::parse($period.'-01')->translatedFormat('F').' sudah ditutup. Pilih tanggal di bulan berjalan atau minta Owner membuka ulang.';
        }
        if ($e) {
            self::fail($e);
        }
        $no = 'JM-'.now()->format('ymd').'-'.str_pad((string) (DB::table('e_journals')->where('source', 'manual')->count() + 1), 4, '0', STR_PAD_LEFT);
        $j = Entity::for('journals')->newQuery()->create(['journal_no' => $no, 'date' => $d['date'], 'description' => trim($d['description']), 'debit_account_id' => $d['debit_account_id'],
            'credit_account_id' => $d['credit_account_id'], 'amount' => round((float) $d['amount'], 2), 'outlet_id' => ($d['outlet_id'] ?? '') ?: null,
            'is_active' => false, 'status' => 'pending', 'source' => 'manual', 'created_by' => $by->id]);
        self::approval('journal', $j->id, "Jurnal manual $no: ".trim($d['description']), (float) $d['amount'], [], $by);
    }

    // ---- Setoran kasir (FN5) ----
    public static function receiveDeposit(CashDeposit $dep, float $bank, ?string $reason, User $by): string
    {
        abort_unless(($dep->finance_status ?? 'waiting') === 'waiting', 409, 'Setoran sudah diproses.');
        $diff = round($bank - (float) $dep->actual, 2);
        if ($diff != 0.0 && trim((string) $reason) === '') {
            self::fail(['reason' => 'Ada selisih '.self::rp($diff).'. Isi alasan selisih.']);
        }
        $dep->update(['bank_amount' => $bank, 'diff_reason' => $reason, 'received_by' => $by->id]);
        if (abs($diff) > (float) config('erp.finance.deposit_diff_limit', 50000)) {
            $dep->update(['finance_status' => 'pending_approval']);
            self::approval('deposit_diff', $dep->id, 'Selisih setoran '.self::rp($diff).' ('.($diff < 0 ? 'kurang' : 'lebih').')', abs($diff), [], $by);

            return 'Selisih di atas batas, menunggu persetujuan Owner.';
        }
        self::postDeposit($dep);

        return 'Setoran diterima.';
    }

    private static function postDeposit(CashDeposit $dep): void
    {
        $coa = AutoJournal::ensureCoa();
        $bank = (float) $dep->bank_amount;
        $diff = round($bank - (float) $dep->actual, 2);
        $date = now()->toDateString();
        AutoJournal::post("SET-{$dep->id}", $date, 'Setoran kasir '.$dep->business_date?->format('d/m/Y'), $coa['1102'], $coa['1101'], $bank, $dep->outlet_id);
        if ($diff < 0) {
            AutoJournal::post("SET-{$dep->id}-S", $date, 'Selisih setoran kurang: '.$dep->diff_reason, $coa['5910'], $coa['1101'], -$diff, $dep->outlet_id);
        } elseif ($diff > 0) {
            AutoJournal::post("SET-{$dep->id}-S", $date, 'Selisih setoran lebih: '.$dep->diff_reason, $coa['1101'], $coa['4901'], $diff, $dep->outlet_id);
        }
        $dep->update(['finance_status' => 'received', 'received_at' => now()]);
    }

    // ---- Rekonsiliasi bank (FN6, FN7) ----
    /** CSV: tanggal;keterangan;nominal (pemisah koma atau titik koma, baris judul boleh ada). Nominal positif = uang masuk. */
    public static function uploadStatement(string $content, string $bank, User $by): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($content)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $c = str_getcsv($line, str_contains($line, ';') ? ';' : ',');
            if (count($c) < 3) {
                self::fail(['file' => "Format file tidak dikenali. Gunakan format mutasi $bank: tanggal;keterangan;nominal."]);
            }
            $raw = preg_replace('/[^\d\-,.]/', '', (string) end($c));
            // Format Indonesia: titik = ribuan, koma = desimal. "125500.50" (satu titik + 1–2 digit) tetap dibaca desimal.
            $amount = preg_match('/^-?\d+\.\d{1,2}$/', $raw) ? (float) $raw : (float) str_replace(',', '.', str_replace('.', '', $raw));
            try {
                $date = Carbon::parse(str_replace('/', '-', trim($c[0])))->toDateString();
            } catch (\Throwable) {
                if (! $rows) {
                    continue; // baris judul
                }
                self::fail(['file' => "Format file tidak dikenali. Gunakan format mutasi $bank: tanggal;keterangan;nominal."]);
            }
            $rows[] = ['date' => $date, 'description' => trim($c[1]), 'amount' => $amount];
        }
        if (! $rows) {
            self::fail(['file' => "Format file tidak dikenali. Gunakan format mutasi $bank: tanggal;keterangan;nominal."]);
        }
        $batch = now()->format('YmdHis');
        $matched = 0;
        foreach ($rows as $r) {
            $id = (string) Str::uuid();
            $journal = self::findMatch($r['date'], $r['amount']);
            DB::table('bank_statement_lines')->insert(['id' => $id, 'batch' => $batch, 'bank_account' => $bank, 'date' => $r['date'], 'description' => $r['description'], 'amount' => $r['amount'],
                'status' => $journal ? 'matched' : 'unmatched', 'journal_id' => $journal, 'uploaded_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
            $matched += $journal ? 1 : 0;
        }
        self::audit('bank_statement_lines', $batch, 'uploaded', ['rows' => count($rows), 'matched' => $matched]);

        return ['rows' => count($rows), 'matched' => $matched];
    }

    /** Transaksi Bank di sistem: nominal sama (masuk = debit Bank, keluar = kredit Bank), tanggal ±n hari, belum dicocokkan. */
    public static function candidates(string $date, float $amount)
    {
        $bank = AutoJournal::ensureCoa()['1102'];
        $days = (int) config('erp.finance.match_days', 3);

        return DB::table('e_journals')->where('is_active', true)->where('status', 'posted')->where($amount >= 0 ? 'debit_account_id' : 'credit_account_id', $bank)
            ->where('amount', round(abs($amount), 2))->whereBetween('date', [Carbon::parse($date)->subDays($days)->toDateString(), Carbon::parse($date)->addDays($days)->toDateString()])
            ->whereNotIn('id', DB::table('bank_statement_lines')->whereNotNull('journal_id')->pluck('journal_id'))->orderBy('date');
    }

    private static function findMatch(string $date, float $amount): ?string
    {
        return self::candidates($date, $amount)->value('id');
    }

    public static function matchLine(string $lineId, ?string $journalId, ?string $note): void
    {
        $line = DB::table('bank_statement_lines')->where('id', $lineId)->firstOrFail();
        abort_if($line->status === 'matched', 409, 'Baris sudah cocok.');
        if ($journalId) {
            abort_if(DB::table('bank_statement_lines')->where('journal_id', $journalId)->exists(), 409, 'Transaksi ini sudah dicocokkan dengan baris mutasi lain.');
            DB::table('bank_statement_lines')->where('id', $lineId)->update(['status' => 'matched', 'journal_id' => $journalId, 'updated_at' => now()]);
        } else {
            if (trim((string) $note) === '') {
                self::fail(['note' => 'Isi keterangan tindak lanjut.']);
            }
            DB::table('bank_statement_lines')->where('id', $lineId)->update(['status' => 'follow_up', 'note' => $note, 'updated_at' => now()]);
        }
        self::audit('bank_statement_lines', $lineId, $journalId ? 'matched' : 'follow_up');
    }

    // ---- Piutang (FN8, FN9) ----
    public static function receivableRemaining(object $r): float
    {
        return round((float) $r->amount - (float) $r->paid_amount - (float) $r->written_off, 2);
    }

    public static function payReceivable(string $id, float $amount, string $date, User $by): void
    {
        $r = DB::table('receivables')->where('id', $id)->firstOrFail();
        $rest = self::receivableRemaining($r);
        if ($amount <= 0) {
            self::fail(['amount' => 'Isi nominal lebih dari Rp0.']);
        }
        if ($amount > $rest + 0.001) {
            self::fail(['amount' => 'Pelunasan melebihi sisa piutang '.self::rp($rest).'.']);
        }
        $coa = AutoJournal::ensureCoa();
        AutoJournal::post('AR-PAY-'.Str::uuid(), $date, "Pelunasan piutang {$r->payer_label}", $coa['1102'], $coa['1201'], $amount, $r->outlet_id);
        DB::table('receivables')->where('id', $id)->update(['paid_amount' => (float) $r->paid_amount + $amount, 'status' => $amount >= $rest - 0.001 ? 'paid' : 'partial', 'updated_at' => now()]);
        self::audit('receivables', $id, 'paid', ['amount' => $amount]);
    }

    public static function requestWriteOff(string $id, float $amount, ?string $reason, User $by): void
    {
        $r = DB::table('receivables')->where('id', $id)->firstOrFail();
        $rest = self::receivableRemaining($r);
        if ($amount <= 0) {
            self::fail(['amount' => 'Isi nominal lebih dari Rp0.']);
        }
        if ($amount > $rest + 0.001) {
            self::fail(['amount' => 'Pelunasan melebihi sisa piutang '.self::rp($rest).'.']);
        }
        if (trim((string) $reason) === '') {
            self::fail(['reason' => 'Isi alasan klaim ditolak.']);
        }
        abort_if(DB::table('finance_approvals')->where('type', 'write_off')->where('ref_id', $id)->where('status', 'pending')->exists(), 409, 'Sudah ada pengajuan hapus buku yang menunggu.');
        self::approval('write_off', $id, "Hapus buku klaim ditolak {$r->payer_label}: $reason", $amount, ['reason' => $reason], $by);
    }

    // ---- Hutang (FN10) ----
    public static function payPayable(string $id, float $amount, string $date, User $by): string
    {
        $p = DB::table('payables')->where('id', $id)->firstOrFail();
        $rest = round((float) $p->amount - (float) $p->paid_amount, 2);
        if ($amount <= 0) {
            self::fail(['amount' => 'Isi nominal lebih dari Rp0.']);
        }
        if ($amount > $rest + 0.001) {
            self::fail(['amount' => 'Pembayaran melebihi sisa hutang '.self::rp($rest).'.']);
        }
        abort_if(DB::table('finance_approvals')->where('type', 'payable')->where('ref_id', $id)->where('status', 'pending')->exists(), 409, 'Pembayaran hutang ini masih menunggu persetujuan.');
        if ($amount > (float) config('erp.finance.payable_limit', 10000000)) {
            self::approval('payable', $id, "Bayar hutang {$p->supplier_name} ({$p->number})", $amount, ['date' => $date], $by);

            return 'Pembayaran di atas '.self::rp((float) config('erp.finance.payable_limit')).', menunggu persetujuan Owner.';
        }
        self::postPayable($p, $amount, $date);

        return 'Hutang dibayar.';
    }

    private static function postPayable(object $p, float $amount, string $date): void
    {
        $coa = AutoJournal::ensureCoa();
        AutoJournal::post('AP-PAY-'.Str::uuid(), $date, "Bayar hutang {$p->supplier_name} ({$p->number})", $coa['2101'], $coa['1102'], $amount);
        DB::table('payables')->where('id', $p->id)->increment('paid_amount', $amount, ['updated_at' => now()]);
        self::audit('payables', $p->id, 'paid', ['amount' => $amount]);
    }

    public static function payableStatus(object $p, bool $pending = false): string
    {
        $rest = (float) $p->amount - (float) $p->paid_amount;

        return match (true) {
            $rest <= 0.001 => 'Lunas',
            $pending => 'Menunggu persetujuan',
            (float) $p->paid_amount > 0 => 'Lunas sebagian',
            $p->due_date <= today()->toDateString() => 'Jatuh tempo',
            default => 'Belum jatuh tempo',
        };
    }

    // ---- Fee (FN11) ----
    public static function payFees(string $doctorId, User $by): string
    {
        $fees = Entity::for('doctor_fees')->newQuery()->where('doctor_id', $doctorId)->where('status', 'unpaid')->whereNull('payslip_id')->get();
        abort_if($fees->isEmpty(), 409, 'Tidak ada fee yang belum dibayar.');
        $total = round($fees->sum('amount'), 2);
        if ($total > (float) config('erp.finance.fee_limit', 10000000)) {
            abort_if(DB::table('finance_approvals')->where('type', 'fee')->where('ref_id', $doctorId)->where('status', 'pending')->exists(), 409, 'Pembayaran fee dokter ini masih menunggu persetujuan.');
            self::approval('fee', $doctorId, 'Bayar fee '.$fees->first()->doctor_name.' ('.$fees->count().' item)', $total, ['ids' => $fees->pluck('id')->all()], $by);

            return 'Fee di atas batas, menunggu persetujuan Owner.';
        }
        self::postFees($fees);

        return 'Fee dibayar dan dicatat sebagai biaya.';
    }

    private static function postFees($fees): void
    {
        $coa = AutoJournal::ensureCoa();
        DB::transaction(function () use ($fees, $coa) {
            $e = Entity::for('expenses')->newQuery()->create([
                'date' => today()->toDateString(), 'category' => 'Fee dokter', 'amount' => round($fees->sum('amount'), 2), 'account_id' => $coa['5300'],
                'description' => 'Fee '.$fees->first()->doctor_name.' ('.$fees->count().' item)', 'is_active' => true,
            ]);
            foreach ($fees as $f) {
                $f->update(['status' => 'paid']);
            }
            AutoJournal::post("EXP-{$e->id}", (string) $e->date, 'Biaya: Fee dokter', $coa['5300'], $coa['1101'], (float) $e->amount);
        });
    }

    // ---- Persetujuan Owner (FN4) ----
    public static function decide(string $id, bool $approve, ?string $reason, User $owner): void
    {
        $a = DB::table('finance_approvals')->where('id', $id)->firstOrFail();
        abort_unless($a->status === 'pending', 409, 'Pengajuan sudah diputuskan.');
        abort_if((int) $a->requested_by === $owner->id, 403, 'Tidak bisa menyetujui pengajuan sendiri.');
        if (! $approve && trim((string) $reason) === '') {
            self::fail(['reason' => 'Isi alasan penolakan.']);
        }
        DB::transaction(function () use ($a, $approve, $reason, $owner) {
            $payload = json_decode((string) $a->payload, true) ?: [];
            $coa = AutoJournal::ensureCoa();
            match ($a->type) {
                'journal' => DB::table('e_journals')->where('id', $a->ref_id)->update($approve
                    ? ['status' => 'posted', 'is_active' => true, 'approved_by' => $owner->id, 'updated_at' => now()]
                    : ['status' => 'rejected', 'reject_reason' => $reason, 'approved_by' => $owner->id, 'updated_at' => now()]),
                'deposit_diff' => $approve ? self::postDeposit(CashDeposit::findOrFail($a->ref_id)) : CashDeposit::findOrFail($a->ref_id)->update(['finance_status' => 'waiting']),
                'write_off' => $approve ? (function () use ($a, $coa) {
                    $r = DB::table('receivables')->where('id', $a->ref_id)->first();
                    AutoJournal::post('AR-WO-'.$a->id, today()->toDateString(), "Hapus buku klaim {$r->payer_label}", $coa['5920'], $coa['1201'], (float) $a->amount, $r->outlet_id);
                    DB::table('receivables')->where('id', $r->id)->update(['written_off' => (float) $r->written_off + (float) $a->amount, 'status' => 'written_off', 'updated_at' => now()]);
                })() : null,
                'payable' => $approve ? self::postPayable(DB::table('payables')->where('id', $a->ref_id)->first(), (float) $a->amount, $payload['date'] ?? today()->toDateString()) : null,
                'po' => $approve ? Entity::for('purchase_orders')->newQuery()->findOrFail($a->ref_id)->update(['status' => 'ordered'])
                    : Entity::for('purchase_orders')->newQuery()->findOrFail($a->ref_id)->update(['status' => 'draft']),
                'fee' => $approve ? self::postFees(Entity::for('doctor_fees')->newQuery()->whereIn('id', $payload['ids'] ?? [])->where('status', 'unpaid')->get()) : null,
                default => null,
            };
            DB::table('finance_approvals')->where('id', $a->id)->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $owner->id, 'decided_at' => now(),
                'reject_reason' => $approve ? null : $reason, 'updated_at' => now()]);
        });
        self::audit('finance_approvals', $id, $approve ? 'approved' : 'rejected', ['reason' => $reason]);
    }

    // ---- Tutup buku (FN13, FN14) ----
    /** Hal yang belum beres sebelum tutup bulan (PT-10: boleh lanjut dengan alasan). */
    public static function closeWarnings(string $period): array
    {
        $w = [];
        $end = Carbon::parse($period.'-01')->endOfMonth()->toDateString();
        $dep = DB::table('cash_deposits')->where('business_date', '<=', $end)->where('finance_status', '!=', 'received')->count();
        if ($dep) {
            $w[] = "$dep setoran kasir belum diterima.";
        }
        $lines = DB::table('bank_statement_lines')->where('date', '<=', $end)->where('status', 'unmatched')->count();
        if ($lines) {
            $w[] = "$lines baris mutasi bank belum cocok.";
        }
        foreach (\App\Core\Reporting\OwnerDashboard::staleOutlets() as $o) {
            $w[] = "Data {$o->name} mungkin belum lengkap.";
        }

        return $w;
    }

    public static function close(string $period, ?string $reason, User $by): void
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $period), 422);
        abort_if(Closing::isClosed($period), 409, 'Bulan sudah ditutup.');
        $warnings = self::closeWarnings($period);
        if ($warnings && trim((string) $reason) === '') {
            self::fail(['reason' => implode(' ', $warnings).' Isi alasan untuk tetap menutup bulan.']);
        }
        DB::table('finance_periods')->updateOrInsert(['period' => $period], ['status' => 'closed', 'note' => $reason, 'closed_by' => $by->id, 'closed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        self::audit('finance_periods', $period, 'closed', ['reason' => $reason]);
    }

    public static function reopen(string $period, ?string $reason, User $owner): void
    {
        abort_unless(Closing::isClosed($period), 409, 'Bulan belum ditutup.');
        if (trim((string) $reason) === '') {
            self::fail(['reason' => 'Isi alasan membuka ulang bulan.']);
        }
        DB::table('finance_periods')->where('period', $period)->update(['status' => 'reopened', 'reopened_by' => $owner->id, 'reopened_at' => now(), 'reopen_reason' => $reason, 'updated_at' => now()]);
        self::audit('finance_periods', $period, 'reopened', ['reason' => $reason]);
    }
}
