@extends('layouts.app')
@section('title', 'Pemeriksaan Lab '.$visit->queue_code)
@section('content')
@php
    $p = $visit->patient;
    $c = $visit->consultation;
    $unpaid = $orders->contains('status', 'awaiting_payment');
    $canSample = $orders->contains('status', 'awaiting_sample');
    $inWork = $orders->whereIn('status', ['sampled', 'resulted']);
    $sampled = $orders->firstWhere('sample_code', '!=', null);
    $flagClass = ['kritis' => 'badge-error', 'tinggi' => 'badge-warning', 'rendah' => 'badge-warning', 'normal' => 'badge-ghost'];
@endphp
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="{{ route('lab.index') }}" class="text-sm text-base-content/65">← Antrian Lab</a>
        <h1 class="text-2xl font-semibold"><span class="font-mono text-primary">{{ $visit->queue_code }}</span> {{ $p->name }}</h1>
        <p class="text-sm text-base-content/70">Lahir {{ $p->birth_date?->format('d/m/Y') }} · No. RM {{ $p->mrn }} · {{ config("erp.payers.{$visit->payer_type}") }}@if($visit->payer_requested) (sementara)@endif</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if($sampled)<a target="_blank" class="btn btn-sm btn-outline" href="{{ route('lab.label', $visit) }}">Cetak label sampel</a>@endif
        @if($orders->contains('status', 'validated'))<a target="_blank" class="btn btn-sm btn-outline" href="{{ route('lab.print', $visit) }}">Cetak Hasil</a>@endif
    </div>
</div>
@if(session('print_label'))<script>window.addEventListener('load', () => window.open(@json(route('lab.label', $visit)), '_blank'));</script>@endif
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="grid gap-4 lg:grid-cols-3">
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm lg:col-span-1">
        <h2 class="font-semibold mb-2">Order</h2>
        <dl class="space-y-1">
            <div><dt class="inline text-base-content/65">Dokter pengirim:</dt> <dd class="inline">{{ $orders->first()->doctor_name ?? '—' }}</dd></div>
            <div><dt class="inline text-base-content/65">Diagnosa:</dt> <dd class="inline">{{ collect($c?->diagnoses ?? [])->map(fn ($d) => $d['icd10'].' '.($d['name'] ?? ''))->join(', ') ?: '—' }}</dd></div>
            <div><dt class="inline text-base-content/65">Catatan klinis:</dt> <dd class="inline">{{ $c?->assessment ?: '—' }}</dd></div>
            <div><dt class="inline text-base-content/65">Pemeriksaan:</dt> <dd class="inline">{{ $orders->pluck('test_name')->join(', ') }}</dd></div>
        </dl>
        <h2 class="font-semibold mt-4 mb-2">Sampel</h2>
        @if($sampled)
            <p>{{ $sampled->sample_code }} · {{ $orders->pluck('sample_type')->filter()->unique()->join(', ') ?: '—' }}</p>
            <p class="text-base-content/65">Diambil {{ $sampled->sampled_at?->format('d/m/Y H.i') }} oleh {{ $sampled->sampled_by_name }}</p>
        @else<p class="text-base-content/65">Belum diambil.</p>@endif
        @foreach($orders->flatMap(fn ($o) => $o->rejections ?? [])->unique('at') as $rj)<p class="mt-1 text-xs text-warning">Ditolak {{ \Illuminate\Support\Carbon::parse($rj['at'])->format('H.i') }} ({{ $rj['by'] }}): {{ $rj['reason'] }}</p>@endforeach

        @if($unpaid)
            <div class="alert alert-warning mt-4 text-sm">Order belum dibayar. Arahkan pasien ke kasir dulu.</div>
        @elseif($canSample)
            <form method="POST" action="{{ route('lab.sample', $visit) }}" class="mt-4 space-y-2">@csrf
                <label class="flex items-start gap-2"><input type="checkbox" name="identity_confirmed" value="1" class="checkbox checkbox-sm mt-0.5"> Nama dan tanggal lahir sudah dikonfirmasi ke pasien</label>
                <button class="btn btn-primary w-full">Ambil Sampel</button>
            </form>
        @endif
        @if($orders->every(fn ($o) => in_array($o->status, ['awaiting_payment', 'awaiting_sample'])))
            <details class="mt-4"><summary class="cursor-pointer text-error">Batalkan Order</summary>
                <form method="POST" action="{{ route('lab.cancel', $visit) }}" class="mt-2 space-y-2">@csrf
                    <input name="reason" class="w-full border rounded-lg px-3 py-2" placeholder="Alasan pembatalan"><button class="btn btn-sm btn-error btn-outline">Batalkan order lab</button></form>
            </details>
        @endif
    </div>

    <div class="bg-base-100 rounded-xl shadow p-4 text-sm lg:col-span-2">
        <h2 class="font-semibold mb-2">Hasil</h2>
        <form method="POST" action="{{ route('lab.results', $visit) }}" id="result-form">@csrf
        <div class="overflow-x-auto"><table class="table table-sm">
            <thead><tr><th>Pemeriksaan</th><th>Nilai</th><th>Satuan</th><th>Rujukan</th><th>Penanda</th><th>Sumber</th><th>Status</th></tr></thead>
            <tbody>
            @foreach($orders as $o)
                @php $t = $tests[$o->test_id] ?? null; $editable = in_array($o->status, ['sampled', 'resulted']); $opts = $t?->options ? array_map('trim', explode(',', $t->options)) : []; @endphp
                @if($t?->isPanel())
                @php $cur = collect($o->result_components ?? [])->keyBy('code'); @endphp
                <tr class="bg-base-200/50" data-panel="{{ $o->id }}">
                    <td colspan="4" class="font-medium">{{ $o->test_name }} @error("values.$o->id")<div class="text-error text-xs font-normal">{{ $message }}</div>@enderror</td>
                    <td>@if($o->result_flag)<span class="badge badge-sm {{ $flagClass[$o->result_flag] }}">{{ \App\Core\Support\LabStatus::FLAGS[$o->result_flag] }}</span>@endif</td>
                    <td class="text-xs">{{ $o->result_source ? ($o->result_source === 'alat' ? 'Alat' : 'Diketik') : '' }}</td>
                    <td class="text-xs whitespace-nowrap">{{ $o->status_label }}@if($o->corrected) · Dikoreksi @endif @if($o->self_validated)<span class="badge badge-xs badge-warning" title="Diisi dan divalidasi oleh analis yang sama">Validasi sendiri</span>@endif</td>
                </tr>
                @foreach($t->components as $c)
                    @php $r = $cur[$c['code']] ?? null; @endphp
                    <tr>
                        <td class="pl-6">{{ $c['name'] }}</td>
                        <td>@if($editable)<input name="values[{{ $o->id }}][{{ $c['code'] }}]" value="{{ old("values.$o->id.{$c['code']}", $r['value'] ?? '') }}" inputmode="decimal" class="w-28 border rounded px-2 py-1 @error("values.$o->id.{$c['code']}") input-error @enderror" aria-label="Hasil {{ $c['name'] }}">
                                @error("values.$o->id.{$c['code']}")<div class="text-error text-xs">{{ $message }}</div>@enderror
                            @else<strong>{{ $r['value'] ?? '—' }}</strong>@endif</td>
                        <td>{{ $c['unit'] ?? '' }}</td>
                        <td class="text-xs">{{ \App\Core\Lab\SupportOrders::refText($c) }}</td>
                        <td>@if($r['flag'] ?? null)<span class="badge badge-sm {{ $flagClass[$r['flag']] }}">{{ \App\Core\Support\LabStatus::FLAGS[$r['flag']] }}</span>@endif</td>
                        <td></td><td></td>
                    </tr>
                @endforeach
                @else
                <tr>
                    <td>{{ $o->test_name }}</td>
                    <td>@if($editable)
                            @if(! ($t?->numeric ?? true) && $opts)<select name="values[{{ $o->id }}]" class="border rounded px-2 py-1 @error("values.$o->id") input-error @enderror"><option value="">—</option>@foreach($opts as $op)<option @selected(old("values.$o->id", $o->result_value) === $op)>{{ $op }}</option>@endforeach</select>
                            @else<input name="values[{{ $o->id }}]" value="{{ old("values.$o->id", $o->result_value) }}" inputmode="{{ ($t?->numeric ?? true) ? 'decimal' : 'text' }}" class="w-28 border rounded px-2 py-1 @error("values.$o->id") input-error @enderror" aria-label="Hasil {{ $o->test_name }}">@endif
                        @else<strong>{{ $o->result_value ?? '—' }}</strong>@endif</td>
                    <td>{{ $o->unit }}</td>
                    <td class="text-xs">{{ $o->ref_range }}</td>
                    <td>@if($o->result_flag)<span class="badge badge-sm {{ $flagClass[$o->result_flag] }}">{{ \App\Core\Support\LabStatus::FLAGS[$o->result_flag] }}</span>@endif</td>
                    <td class="text-xs">{{ $o->result_source ? ucfirst($o->result_source === 'alat' ? 'Alat' : 'Diketik') : '' }}</td>
                    <td class="text-xs whitespace-nowrap">{{ $o->status_label }}@if($o->corrected) · Dikoreksi @endif @if($o->self_validated)<span class="badge badge-xs badge-warning" title="Diisi dan divalidasi oleh analis yang sama">Validasi sendiri</span>@endif</td>
                </tr>
                @endif
            @endforeach
            </tbody>
        </table></div>
        @if($inWork->isNotEmpty())
            <label class="mt-3 block"><span class="text-base-content/65">Catatan analis</span><textarea name="notes" rows="2" class="w-full border rounded-lg px-3 py-2">{{ old('notes', $inWork->first()->result_notes) }}</textarea></label>
            @php $entrants = $inWork->pluck('result_by_name')->filter()->unique(); $mine = $inWork->contains(fn ($o) => (int) $o->result_by === (int) auth()->id()); @endphp
            @if($entrants->isNotEmpty())<p class="mt-2 text-xs text-base-content/65" data-entrant>Hasil diisi oleh {{ $entrants->join(', ') }}.@if($mine && \App\Modules\Laboratory\Http\LabController::hasOtherAnalyst(auth()->id())) Validasi harus oleh analis lain.@endif</p>@endif
            @error('validate')<div class="alert alert-error mt-2 text-sm" role="alert">{{ $message }}</div>@enderror
            <div class="mt-3 flex flex-wrap justify-end gap-2">
                <button class="btn btn-outline">Simpan Hasil</button>
                <button formaction="{{ route('lab.validate', $visit) }}" class="btn btn-primary" onclick="return confirm('Validasi hasil? Hasil akan tampil di RME.')">Validasi</button>
            </div>
        @endif
        </form>
        @if($orders->contains('status', 'sampled'))
            <details class="mt-3"><summary class="cursor-pointer text-warning">Tolak Sampel</summary>
                <form method="POST" action="{{ route('lab.reject', $visit) }}" class="mt-2 flex flex-wrap gap-2">@csrf<input name="reason" class="flex-1 border rounded-lg px-3 py-2" placeholder="Alasan, mis. hemolisis, volume kurang"><button class="btn btn-sm btn-warning btn-outline">Tolak Sampel</button></form>
            </details>
        @endif
        @if($orders->contains('status', 'validated'))
            <h3 class="font-semibold mt-5 mb-2">Koreksi Hasil</h3>
            @foreach($orders->where('status', 'validated') as $o)
                @php $ct = $tests[$o->test_id] ?? null; @endphp
                <form method="POST" action="{{ route('lab.correct', $o) }}" class="mb-2 flex flex-wrap items-center gap-2">@csrf
                    <span class="w-40">{{ $o->test_name }}</span>@if($ct?->isPanel())@foreach($ct->components as $c)<input name="components[{{ $c['code'] }}]" placeholder="{{ $c['name'] }}" aria-label="Nilai baru {{ $c['name'] }}" inputmode="decimal" class="w-24 border rounded px-2 py-1">@endforeach @else<input name="value" placeholder="Nilai baru" class="w-28 border rounded px-2 py-1">@endif<input name="reason" placeholder="Alasan koreksi" class="flex-1 border rounded px-2 py-1"><button class="btn btn-xs btn-outline">Koreksi Hasil</button>
                </form>
                @foreach($o->versions ?? [] as $ver)<p class="ml-40 text-xs text-base-content/65">Versi lama: {{ $ver['value'] }} (divalidasi {{ $ver['validated_by'] }}) · diganti {{ \Illuminate\Support\Carbon::parse($ver['replaced_at'])->format('d/m H.i') }} oleh {{ $ver['replaced_by'] }}: {{ $ver['reason'] }}</p>@endforeach
            @endforeach
        @endif
    </div>
</div>
@endsection
