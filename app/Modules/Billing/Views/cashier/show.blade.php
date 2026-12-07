@extends('layouts.app')
@section('title', 'Pembayaran '.$invoice->number)
@section('content')
@php
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $v = $invoice->visit; $p = $v?->patient;
    $fee = (float) config('erp.credit_card_fee_percent', 0);
    $oldRows = old('rows', [['payer_type' => 'pasien', 'method' => 'tunai', 'amount' => $invoice->remaining ?: '']]);
@endphp
@include('billing::cashier._nav', ['title' => 'Pembayaran Tagihan'])
@if($v && \App\Core\Emr\ReferralService::pickupPending($v->id))<div class="alert alert-info mb-4 text-sm" data-referral-reminder>Ingatkan pasien: ambil surat rujukan di Pendaftaran</div>@endif
@if(session('print_receipt'))<div class="alert alert-info mb-4 text-sm">Kwitansi {{ session('print_receipt') }} <a target="_blank" class="link font-medium" href="{{ route('billing.receipt', [$invoice, 'no' => session('print_receipt')]) }}">Cetak kwitansi</a></div>@endif

<div class="bg-base-100 rounded-xl shadow p-4 mb-4 text-sm">
    <p class="text-lg font-semibold"><span class="font-mono text-primary">{{ $v?->queue_code }}</span> {{ $p?->name }}</p>
    <p class="text-base-content/70">No. RM {{ $p?->mrn }} · Penjamin {{ $v ? config("erp.payers.{$v->payer_type}") : '—' }}@if($v?->payer_requested) (sementara)@endif · Tagihan {{ $invoice->number }} · <span class="badge badge-sm">{{ $invoice->status_label }}</span></p>
</div>

<div class="grid gap-4 lg:grid-cols-5">
<div class="lg:col-span-3 space-y-4">
    <div class="bg-base-200 rounded-xl p-3 sm:p-5">@include('billing::cashier._paper', ['inv' => $invoice, 'cov' => $coverageByItem])</div>

    @if($rx)@include('billing::cashier._rx', ['rx' => $rx])@endif
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm"><table class="w-full">
        <tr><td>Total tagihan</td><td class="text-right tabular-nums">{{ $rp($invoice->total) }}</td></tr>
        @foreach($invoice->coverage ?? [] as $c)<tr><td>Ditanggung {{ $c['label'] }}</td><td class="text-right tabular-nums">− {{ $rp($c['amount']) }}</td></tr>@endforeach
        @foreach($requests->where('type', 'discount')->where('status', 'approved') as $dq)<tr><td>Diskon (disetujui {{ $dq->decider?->name }})</td><td class="text-right tabular-nums">− {{ $rp($dq->amount) }}</td></tr>@endforeach
        @if($invoice->paid > 0)<tr><td>Pembayaran sebelumnya</td><td class="text-right tabular-nums">− {{ $rp($invoice->paid) }}</td></tr>@endif
        <tr class="border-t font-semibold text-lg"><td>Sisa dibayar pasien</td><td class="text-right tabular-nums" id="due" data-due="{{ $invoice->remaining }}">{{ $rp($invoice->remaining) }}</td></tr>
        @if($invoice->overpaid > 0)<tr class="text-warning font-medium"><td>Kelebihan bayar</td><td class="text-right tabular-nums">{{ $rp($invoice->overpaid) }}</td></tr>@endif
    </table></div>

    <div class="bg-base-100 rounded-xl shadow p-4 text-sm">
        <h2 class="font-semibold mb-2">Pembayaran</h2>
        @forelse($invoice->payments as $pay)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t py-1.5"><span>{{ $pay->paid_at->format('d/m H.i') }} · {{ $pay->method === 'deposit' ? 'Dipotong dari deposit' : config("erp.payment_methods.{$pay->method}", $pay->method) }} · {{ $pay->payer_note }}@if($pay->reference) · Ref {{ $pay->reference }}@endif
                @if($pay->kind === 'deposit') <span class="badge badge-sm badge-info">Deposit</span>
                @elseif($pay->kind === 'deposit_refund') <span class="text-warning">(Pengembalian kelebihan deposit)</span>
                @elseif($pay->kind !== 'payment') <span class="text-error">({{ $pay->kind === 'refund' ? 'Refund' : 'Pembalik void' }}: {{ $pay->reason }})</span>@endif
                @if($pay->status === 'pending_void') <span class="badge badge-sm badge-warning">Menunggu void</span>@elseif($pay->status === 'voided') <span class="badge badge-sm badge-error">Di-void</span>@endif</span>
                <span class="tabular-nums {{ $pay->amount < 0 ? 'text-error' : '' }}">{{ $rp($pay->amount) }}</span>
                @if($pay->kind === 'payment' && $pay->status === 'accepted' && $pay->method !== 'deposit')
                    <details class="w-full"><summary class="cursor-pointer text-xs link">Ajukan Void</summary>
                        <form method="POST" action="{{ route('billing.request', [$invoice, 'void']) }}" class="mt-1 flex flex-wrap gap-2">@csrf<input type="hidden" name="payment_id" value="{{ $pay->id }}">
                            <input name="reason" placeholder="Alasan void" aria-label="Alasan void" class="input input-bordered input-xs flex-1">
                            <select name="refund_method" class="select select-bordered select-xs" aria-label="Uang kembali"><option value="tunai">Tunai</option><option value="saldo">Saldo</option></select>
                            <button class="btn btn-xs btn-error btn-outline">Ajukan Void</button></form></details>
                @endif
            </div>
        @empty<p class="text-base-content/65">Belum ada pembayaran.</p>@endforelse
        @if($requests->isNotEmpty())<div class="mt-2 text-xs text-base-content/70">@foreach($requests as $rq)<div>{{ \App\Models\BillingRequest::TYPES[$rq->type] }} {{ $rp($rq->amount) }} · {{ \App\Models\BillingRequest::STATUS[$rq->status] }}@if($rq->reject_reason) · {{ $rq->reject_reason }}@endif</div>@endforeach</div>@endif
    </div>
</div>

<div class="lg:col-span-2 space-y-4">
@php $adm = \App\Models\Admission::where('invoice_id', $invoice->id)->whereNotNull('checked_in_at')->latest()->first(); @endphp
@if($adm)
    @php $dpPaid = \App\Core\Inpatient\InpatientService::depositPaid($invoice->id); $dpRefund = -(float) \App\Models\Payment::where('invoice_id', $invoice->id)->where('kind', 'deposit_refund')->sum('amount'); @endphp
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-2" data-settlement>
        <h2 class="font-semibold">Rawat inap · kamar {{ $adm->room_code }}</h2>
        <div>Status: <strong>{{ \App\Models\Admission::STATUS[$adm->status] }}</strong> · Deposit diterima {{ $rp($dpPaid) }}@if($dpRefund > 0) · dikembalikan {{ $rp($dpRefund) }}@endif</div>
        @if(\App\Core\Inpatient\InpatientService::depositOverdue($adm))<div class="font-semibold text-error">Deposit lewat 24 jam</div>@endif
        @if($adm->status === 'discharge_ok' && ! $adm->settled_at)
            @if($shift)
            <form method="POST" action="{{ route('billing.settle', $adm) }}" class="space-y-2">@csrf
                <p>Settlement mengunci folio dan memotong deposit dari tagihan.</p>
                @if($dpPaid > $invoice->remaining)<div class="flex gap-4"><span>Kelebihan deposit {{ $rp($dpPaid - $invoice->remaining) }} dikembalikan:</span><label class="flex items-center gap-1"><input type="radio" name="refund_method" value="tunai" class="radio radio-sm"> Tunai</label><label class="flex items-center gap-1"><input type="radio" name="refund_method" value="saldo" class="radio radio-sm"> Saldo</label></div>@endif
                <button class="btn btn-sm btn-primary w-full">Settlement</button></form>
            @else<div class="text-warning">Buka shift dulu untuk settlement.</div>@endif
        @elseif($adm->status === 'admitted')<p class="text-base-content/65">Settlement setelah dokter memberi Izin Pulang.</p>@endif
    </div>
    @if(in_array($adm->status, ['admitted', 'discharge_ok'], true) && ! $adm->settled_at && $shift)
        @include('billing::cashier._deposit_form', ['inv' => $invoice, 'nominal' => \App\Core\Inpatient\InpatientService::depositNominal($adm)])
    @endif
@endif
@if($invoice->status === 'open' && $adm && ! $adm->settled_at)
    <div class="alert alert-info text-sm" role="status">Tagihan rawat inap dibayar lewat <strong>Settlement</strong> setelah Izin Pulang, supaya deposit dipotong dulu.</div>
@endif
@php
    $pendingSupport = $invoice->status === 'open' && ! $adm ? collect()
        ->merge(\App\Models\LabOrder::where('visit_id', $invoice->visit_id)->where('status', 'awaiting_sample')->pluck('test_name'))
        ->merge(\App\Models\RadOrder::where('visit_id', $invoice->visit_id)->whereIn('status', ['awaiting_exam', 'scheduled'])->pluck('exam_name')) : collect();
@endphp
@if($pendingSupport->isNotEmpty())
    <div class="alert alert-warning text-sm" role="status" data-pending-support>Pemeriksaan belum dikerjakan: <strong>{{ $pendingSupport->join(', ') }}</strong>. Pastikan pasien sudah diperiksa, atau minta lab/radiologi membatalkan ordernya, sebelum menerima pembayaran.</div>
@endif
@if($invoice->status === 'open')
    @if($adm && ! $adm->settled_at)
    @elseif(! $shift)
        <div class="alert alert-warning text-sm" role="status">Buka shift dulu sebelum menerima pembayaran. <a class="link" href="{{ route('billing.shift') }}">Buka Shift</a></div>
    @else
    <form method="POST" action="{{ route('billing.accept', $invoice) }}" id="pay-form" class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-3">@csrf
        <h2 class="font-semibold">Baris pembayaran</h2>
        <div id="rows">
        @foreach($oldRows as $i => $r)
            <fieldset class="pay-row border rounded-lg p-3 mb-2 space-y-2" data-row>
                <legend class="px-1 text-xs text-base-content/65">Pembayaran {{ $i + 1 }}</legend>
                <div class="grid grid-cols-2 gap-2">
                    <label>Pembayar<select name="rows[{{ $i }}][payer_type]" class="select select-bordered select-sm w-full" data-payer>@foreach(['pasien' => 'Pasien', 'keluarga' => 'Keluarga', 'lainnya' => 'Lainnya'] as $k => $l)<option value="{{ $k }}" @selected(($r['payer_type'] ?? 'pasien') === $k)>{{ $l }}</option>@endforeach</select></label>
                    <label data-name-wrap>Nama pembayar<input name="rows[{{ $i }}][payer_name]" value="{{ $r['payer_name'] ?? '' }}" class="input input-bordered input-sm w-full"></label>
                    <label>Metode<select name="rows[{{ $i }}][method]" class="select select-bordered select-sm w-full" data-method>@foreach($methods as $k => $l)<option value="{{ $k }}" @selected(($r['method'] ?? 'tunai') === $k)>{{ $l }}</option>@endforeach</select></label>
                    <label>Nominal<input name="rows[{{ $i }}][amount]" value="{{ $r['amount'] ?? '' }}" inputmode="numeric" class="input input-bordered input-sm w-full tabular-nums" data-amount></label>
                    <label data-cash>Uang diterima<input name="rows[{{ $i }}][cash_received]" value="{{ $r['cash_received'] ?? '' }}" inputmode="numeric" class="input input-bordered input-sm w-full" data-received></label>
                    <label data-ref>No. referensi<input name="rows[{{ $i }}][reference]" value="{{ $r['reference'] ?? '' }}" class="input input-bordered input-sm w-full" placeholder="Kode approval / bank + no. ref"></label>
                </div>
                <label data-confirm class="flex items-start gap-2"><input type="checkbox" name="rows[{{ $i }}][confirmed]" value="1" class="checkbox checkbox-sm mt-0.5" @checked(! empty($r['confirmed']))> Dana sudah masuk, sudah dicek di mutasi/notifikasi</label>
                <p data-fee class="text-xs text-base-content/70"></p>
                @foreach(['method', 'amount', 'cash_received', 'reference', 'confirmed', 'payer_name'] as $fld)@error("rows.$i.$fld")<p class="text-xs text-error">{{ $message }}</p>@enderror @endforeach
            </fieldset>
        @endforeach
        </div>
        <button type="button" id="add-row" class="btn btn-sm btn-ghost">+ Tambah Baris</button>
        <p id="max-note" class="hidden text-xs text-base-content/65">Maksimal 3 pembayaran untuk satu tagihan.</p>
        <div class="rounded-lg bg-base-200 p-3 tabular-nums"><div class="flex justify-between"><span>Total dibayar</span><span id="sum-paid">Rp0</span></div><div class="flex justify-between"><span>Sisa</span><span id="sum-left">Rp0</span></div><div class="flex justify-between font-semibold"><span>Kembalian</span><span id="sum-change">Rp0</span></div></div>
        @error('rows')<p class="text-sm text-error">{{ $message }}</p>@enderror
        <div class="flex gap-2"><button class="btn btn-primary flex-1">Terima Pembayaran</button><a href="{{ route('billing.show', $invoice) }}" class="btn btn-ghost">Batal</a></div>
    </form>
    @endif
    <details class="bg-base-100 rounded-xl shadow p-4 text-sm"><summary class="cursor-pointer font-semibold">Ajukan Diskon</summary>
        <form method="POST" action="{{ route('billing.request', [$invoice, 'discount']) }}" class="mt-2 space-y-2">@csrf
            <div class="grid grid-cols-2 gap-2"><label>Nominal<input name="amount" inputmode="numeric" class="input input-bordered input-sm w-full"></label><label>atau Persen<input name="percent" inputmode="decimal" class="input input-bordered input-sm w-full"></label></div>
            <input name="reason" placeholder="Alasan diskon" aria-label="Alasan diskon" class="input input-bordered input-sm w-full"><button class="btn btn-sm btn-outline">Ajukan Diskon</button></form></details>
    @if(! $invoice->deferred_at && \App\Models\ErCase::where('visit_id', $invoice->visit_id)->whereIn('disposition', ['dirujuk', 'meninggal'])->exists())
    <details class="bg-base-100 rounded-xl shadow p-4 text-sm" @if($errors->has('responsible_name') || $errors->has('responsible_phone')) open @endif><summary class="cursor-pointer font-semibold">Ajukan Tagihan Tertunda (IGD)</summary>
        <form method="POST" action="{{ route('billing.request', [$invoice, 'deferred']) }}" class="mt-2 space-y-2">@csrf
            <input name="responsible_name" value="{{ old('responsible_name') }}" placeholder="Nama penanggung jawab" aria-label="Nama penanggung jawab" class="input input-bordered input-sm w-full">
            <input name="responsible_phone" value="{{ old('responsible_phone') }}" placeholder="Nomor HP penanggung jawab" aria-label="Nomor HP penanggung jawab" class="input input-bordered input-sm w-full">
            <input name="reason" placeholder="Alasan (mis. pasien harus segera dirujuk)" aria-label="Alasan tagihan tertunda" class="input input-bordered input-sm w-full"><button class="btn btn-sm btn-outline">Ajukan Tagihan Tertunda</button>
            <p class="text-xs text-base-content/65">Perlu persetujuan supervisor. Sisa tagihan menjadi piutang pasien.</p></form></details>
    @endif
@elseif($invoice->status === 'paid')
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-2">
        <a target="_blank" class="btn btn-sm btn-outline w-full" href="{{ route('billing.receipt', $invoice) }}">Cetak kwitansi</a>
        <details @if($invoice->overpaid > 0) open @endif><summary class="cursor-pointer font-semibold">Ajukan Refund</summary>
            <form method="POST" action="{{ route('billing.request', [$invoice, 'refund']) }}" class="mt-2 space-y-2">@csrf
                <label class="block">Nominal<input name="amount" value="{{ $invoice->overpaid ?: '' }}" inputmode="numeric" class="input input-bordered input-sm w-full"></label>
                <div class="flex gap-4"><label class="flex items-center gap-1"><input type="radio" name="refund_method" value="tunai" class="radio radio-sm"> Tunai</label><label class="flex items-center gap-1"><input type="radio" name="refund_method" value="saldo" class="radio radio-sm"> Saldo</label></div>
                <input name="reason" placeholder="Alasan refund" aria-label="Alasan refund" class="input input-bordered input-sm w-full"><button class="btn btn-sm btn-outline">Ajukan Refund</button></form></details>
    </div>
@endif
</div>
</div>

<script>
(() => {
    const form = document.getElementById('pay-form'); if (!form) return;
    const rows = document.getElementById('rows'), add = document.getElementById('add-row'), max = 3, fee = {{ $fee }};
    const due = parseFloat(document.getElementById('due').dataset.due) || 0;
    const num = v => { v = String(v || '').replace(/[^\d,.-]/g, ''); if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(v)) v = v.replace(/\./g, ''); return parseFloat(v.replace(',', '.')) || 0; };
    const rp = n => 'Rp' + Math.round(n).toLocaleString('id-ID');
    function refresh() {
        let paid = 0, cashOver = 0;
        rows.querySelectorAll('[data-row]').forEach(r => {
            const m = r.querySelector('[data-method]').value, amt = num(r.querySelector('[data-amount]').value);
            paid += amt;
            r.querySelector('[data-cash]').classList.toggle('hidden', m !== 'tunai');
            r.querySelector('[data-ref]').classList.toggle('hidden', m === 'tunai');
            r.querySelector('[data-confirm]').classList.toggle('hidden', !['transfer', 'qris'].includes(m));
            r.querySelector('[data-name-wrap]').classList.toggle('hidden', r.querySelector('[data-payer]').value === 'pasien');
            if (m === 'tunai') { const rec = num(r.querySelector('[data-received]').value); if (rec > amt) cashOver += rec - amt; }
            const f = r.querySelector('[data-fee]');
            f.textContent = m === 'edc_kredit' && amt > 0 ? `Biaya admin kartu kredit ${fee}%: ${rp(amt * fee / 100)} · digesek ${rp(amt + amt * fee / 100)}` : '';
        });
        document.getElementById('sum-paid').textContent = rp(paid);
        document.getElementById('sum-left').textContent = rp(Math.max(0, due - paid));
        document.getElementById('sum-change').textContent = rp(Math.max(0, paid - due) + cashOver);
        const n = rows.querySelectorAll('[data-row]').length;
        add.disabled = n >= max; document.getElementById('max-note').classList.toggle('hidden', n < max);
    }
    add.addEventListener('click', () => {
        const n = rows.querySelectorAll('[data-row]').length; if (n >= max) return;
        const c = rows.querySelector('[data-row]').cloneNode(true);
        c.querySelector('legend').textContent = 'Pembayaran ' + (n + 1);
        c.querySelectorAll('[name]').forEach(el => { el.name = el.name.replace(/rows\[\d+\]/, `rows[${n}]`); if (el.type === 'checkbox') el.checked = false; else if (el.tagName === 'INPUT') el.value = ''; });
        c.querySelectorAll('.text-error').forEach(e => e.remove());
        rows.appendChild(c); refresh();
    });
    form.addEventListener('input', refresh); form.addEventListener('change', refresh); refresh();
})();
</script>
@endsection
