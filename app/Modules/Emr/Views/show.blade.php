@extends('layouts.app')
@section('title', 'Pemeriksaan '.$visit->patient->name)
@section('content')
@php
    $rx = array_values(array_filter(old('prescriptions', $c->prescriptions ?? []), fn ($r) => ! empty($r['drug_name']) && empty($r['components'])));
    $cps = old('compounds') ?? collect($c->prescriptions ?? [])->filter(fn ($r) => ! empty($r['components']))->map(fn ($r) => ['name' => preg_replace('/^Racikan:\s*/', '', $r['drug_name']), 'form' => $r['unit'] ?? '', 'count' => $r['qty'] ?? '', 'instruction' => $r['instruction'] ?? '', 'components' => $r['components']])->values()->all();
    $v = old('vitals', $c->vitals ?: array_intersect_key($visit->triage_data ?? [], array_flip(['td', 'nadi', 'suhu', 'rr', 'bb', 'tb'])));
@endphp
<div class="sticky top-0 z-10 -mx-1 mb-4 rounded-xl border border-base-300 bg-base-100/95 px-4 py-3 shadow-sm backdrop-blur">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold"><span class="mr-1 rounded bg-primary/10 px-2 py-0.5 font-mono text-primary">{{ $visit->queue_code }}</span> {{ $visit->patient->name }}</h1>
            <div class="mt-0.5 text-sm text-base-content/70">{{ $visit->patient->sex === 'L' ? 'Laki-laki' : ($visit->patient->sex === 'P' ? 'Perempuan' : $visit->patient->sex) }} · {{ $visit->patient->age }} th · No. RM {{ $visit->patient->mrn }} · {{ config("erp.polis.{$visit->poli}.label") }}</div>
            <div class="mt-1 flex flex-wrap gap-2 text-sm">
                <span>Penjamin: <strong>{{ config("erp.payers.{$visit->payer_type}") }}</strong>@if($visit->payer_requested) <span class="text-warning">(sementara) – menunggu verifikasi {{ config("erp.payers.{$visit->payer_requested}") }}</span>@endif</span>
                @if($visit->patient->allergies)<span class="rounded bg-error/15 px-2 font-medium text-error">Alergi: {{ $visit->patient->allergies }}</span>@else<span class="text-base-content/65">Tidak ada alergi tercatat</span>@endif
            </div>
        </div>
        <div class="text-right text-sm">
            <span class="badge {{ $locked ? 'badge-success' : 'badge-ghost' }}">RME {{ $locked ? 'Terkunci' : 'Draf' }}</span>
            @unless($locked)<div id="save-status" class="mt-1 text-xs text-base-content/65" aria-live="polite">{{ $c->updated_at && $c->updated_at->ne($c->created_at) ? 'Tersimpan '.$c->updated_at->format('H.i') : '' }}</div>@endunless
        </div>
    </div>
</div>
@if($er ?? null)
    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-error/30 bg-error/5 p-3 text-sm" data-er-banner>
        <strong>IGD {{ $er->ticket }}</strong>
        <span class="badge {{ ['merah' => 'badge-error', 'kuning' => 'badge-warning', 'hijau' => 'badge-success'][$er->category] ?? 'badge-ghost' }}">{{ \App\Models\ErCase::CATEGORY[$er->category] ?? 'Belum triase' }}</span>
        <span>Status: {{ \App\Models\ErCase::STATUS[$er->status] }}</span>
        @if(! $er->triaged_at)<span class="font-medium text-warning">Triase: Belum lengkap</span>@endif
        @if($visit->patient->is_temporary)<span class="font-medium">Pasien sementara</span>@endif
        @if($er->over24h())<span class="font-semibold text-error">Lewat 24 jam</span>@endif
        <a class="link ml-auto" href="{{ route('igd.show', $er) }}">Buka kasus IGD</a>
    </div>
@endif
@if($visit->back_referral)
    <div class="mb-4 rounded-xl border border-info/30 bg-info/5 p-3 text-sm" data-back-referral>Pasien rujuk balik dari <strong>{{ $visit->back_referral['facility_name'] ?? '' }}</strong>, {{ \Illuminate\Support\Carbon::parse($visit->back_referral['date'])->format('d/m/Y') }} (No. {{ $visit->back_referral['number'] }}).
        @if(! empty($visit->back_referral['scan']))<a class="link" target="_blank" href="{{ route('referrals.back-scan', $visit) }}">Buka scan surat</a>@endif</div>
@endif
@if($errors->any() && ! $locked)
    <div class="alert alert-error mb-4 text-sm" role="alert"><div><strong>Perlu dilengkapi:</strong><ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
@endif
@if($visit->triage_data)
    @php $t = $visit->triage_data; @endphp
    <div class="mb-4 rounded-xl border border-info/30 bg-info/5 p-4 text-sm">
        <div class="mb-2 font-semibold">Hasil triase @if(! empty($t['nurse_name']))<span class="font-normal text-base-content/65">· {{ $t['nurse_name'] }}{{ ! empty($t['at']) ? ', '.\Illuminate\Support\Carbon::parse($t['at'])->format('H:i') : '' }}</span>@endif</div>
        <div class="flex flex-wrap gap-x-5 gap-y-1">
            @foreach(['td' => 'TD', 'nadi' => 'Nadi', 'rr' => 'RR', 'suhu' => 'Suhu', 'spo2' => 'SpO₂', 'bb' => 'BB', 'tb' => 'TB'] as $k => $l)
                @if(filled($t[$k] ?? null))<span><span class="text-base-content/65">{{ $l }}</span> <strong>{{ $t[$k] }}</strong>{{ ['td' => ' mmHg', 'nadi' => ' x/mnt', 'rr' => ' x/mnt', 'suhu' => ' °C', 'spo2' => '%', 'bb' => ' kg', 'tb' => ' cm'][$k] }}</span>@endif
            @endforeach
        </div>
        @if(! empty($t['complaint']))<div class="mt-2"><span class="text-base-content/65">Keluhan utama:</span> {{ $t['complaint'] }}</div>@endif
        @if(! empty($t['notes']))<div class="mt-1"><span class="text-base-content/65">Catatan perawat:</span> {{ $t['notes'] }}</div>@endif
    </div>
@endif

@if($locked)<div class="mb-3 flex gap-2 text-sm"><a class="border rounded-lg px-3 py-1.5 btn btn-outline" target="_blank" href="{{ route('emr.print.rx', $visit) }}">Cetak resep</a><a class="border rounded-lg px-3 py-1.5 btn btn-outline" target="_blank" href="{{ route('emr.print.sick', $visit) }}?hari=2">Surat sakit (2 hari)</a></div>@endif
<form method="POST" action="{{ route('emr.save', $visit) }}" class="space-y-4" id="emr-form">
    @csrf @method('PUT')
    <fieldset @disabled($locked) class="space-y-4">
        <div data-section class="bg-base-100 rounded-xl shadow p-4">
            <h2 class="font-semibold mb-2">Tanda vital</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 lg:grid-cols-6 gap-3 text-sm">
                @foreach(['td' => 'TD (mmHg)', 'nadi' => 'Nadi', 'suhu' => 'Suhu °C', 'rr' => 'RR', 'bb' => 'BB (kg)', 'tb' => 'TB (cm)'] as $k => $l)
                    <div><label class="block text-xs text-base-content/65">{{ $l }}</label><input name="vitals[{{ $k }}]" value="{{ $v[$k] ?? '' }}" class="w-full border rounded-lg px-2 py-1.5"></div>
                @endforeach
            </div>
        </div>
        @php
            $dxAll = collect(old('diagnoses', $c->diagnoses ?? []))->filter(fn ($d) => ! empty($d['icd10']))->values();
            $dxText = fn ($d) => trim($d['icd10'].' · '.($d['name'] ?? ''), ' ·');
            $dxPrimary = old('dx_primary', $dxAll->isNotEmpty() ? $dxText($dxAll[0]) : '');
            $dxExtra = old('dx_extra', $dxAll->slice(1)->map($dxText)->values()->all());
            $prRows = collect(old('procedures', $c->procedures ?? []))->filter(fn ($p) => ! empty($p['tariff_id']))->values();
        @endphp
        <datalist id="icd10-list">@foreach(config('icd10') as $code => $name)<option value="{{ $code }} · {{ $name }}"></option>@endforeach</datalist>
        <div data-section class="bg-base-100 rounded-xl shadow p-4 space-y-4 text-sm">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                @foreach(['subjective' => 'Keluhan (Subjektif)', 'objective' => 'Pemeriksaan (Objektif)', 'assessment' => 'Asesmen', 'plan' => 'Rencana (Plan)'] as $k => $l)
                    <div><label for="f-{{ $k }}" class="block mb-1 font-medium">{{ $l }}@if(in_array($k, ['assessment', 'plan'])) <span class="text-error">*</span>@endif</label><textarea id="f-{{ $k }}" name="{{ $k }}" rows="3" class="w-full border rounded-lg px-3 py-2 @error($k) input-error @enderror">{{ old($k, $c->$k) }}</textarea>@error($k)<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror</div>
                @endforeach
                @unless($er ?? null)
                @php $ref = old('referral', $c->referral ?? []); $rk = $ref['kind'] ?? ''; $inp = 'w-full border rounded-lg px-3 py-2'; $dis = $locked ?? false; @endphp
                <fieldset class="sm:col-span-2 rounded-lg border border-base-300 p-3" data-referral><legend class="px-1 font-medium">Rujukan</legend>
                    @if($referralRow)<p class="mb-2 text-xs">Rujukan {{ $referralRow->number }} · {{ \App\Models\Referral::STATUS[$referralRow->status] }}@if($referralRow->revision) · Revisi ke-{{ $referralRow->revision }}@endif</p>@endif
                    <div class="mb-2 flex flex-wrap gap-3">
                        @foreach(['' => 'Tidak dirujuk', 'keluar' => 'Rujukan keluar', 'internal' => 'Rujukan internal (antar poli)'] as $k => $l)
                            <label class="flex items-center gap-1"><input type="radio" name="referral[kind]" value="{{ $k }}" class="radio radio-sm" @checked($rk === $k) @disabled($dis) onchange="this.closest('[data-referral]').querySelectorAll('[data-rk]').forEach(e => e.hidden = e.dataset.rk !== this.value)"> {{ $l }}</label>
                        @endforeach
                    </div>
                    <div data-rk="keluar" @if($rk !== 'keluar') hidden @endif class="grid gap-2 sm:grid-cols-2">
                        <label class="form-control flex flex-col gap-1"><span class="label-text">Faskes tujuan *</span><select name="referral[facility_id]" class="{{ $inp }}" @disabled($dis)><option value="">Pilih faskes</option>@foreach($facilities as $f)<option value="{{ $f->id }}" @selected(($ref['facility_id'] ?? '') === $f->id)>{{ $f->name }}</option>@endforeach</select>
                            @if($facilities->isEmpty())<span class="text-xs text-warning">Master faskes masih kosong. Minta admin menambah di Master Faskes Tujuan Rujukan.</span>@endif @error('referral.facility_id')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                        <label class="form-control flex flex-col gap-1"><span class="label-text">Poli / spesialis tujuan *</span><select name="referral[specialty]" class="{{ $inp }}" @disabled($dis)><option value="">Pilih</option>@foreach(config('erp.referral_specialties') as $k => $l)<option value="{{ $k }}" @selected(($ref['specialty'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>@error('referral.specialty')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                        <label class="form-control flex flex-col gap-1"><span class="label-text">Diagnosa ICD-10 *</span><input name="referral[dx]" list="icd10-list" value="{{ is_array($ref['dx'] ?? null) ? $ref['dx']['icd10'].' · '.$ref['dx']['name'] : ($ref['dx'] ?? $refDefaults['dx']) }}" class="{{ $inp }}" @disabled($dis)>@error('referral.dx')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                        <fieldset class="flex flex-col gap-1"><legend class="label-text">Tingkat kegawatan *</legend><div class="flex flex-wrap gap-3 py-2">@foreach(\App\Models\Referral::URGENCY as $k => $l)<label class="flex items-center gap-1"><input type="radio" name="referral[urgency]" value="{{ $k }}" class="radio radio-sm" @checked(($ref['urgency'] ?? '') === $k) @disabled($dis)> {{ $l }}</label>@endforeach</div>@error('referral.urgency')<span class="text-xs text-error">{{ $message }}</span>@enderror</fieldset>
                        <label class="form-control flex flex-col gap-1 sm:col-span-2"><span class="label-text">Alasan rujuk *</span><input name="referral[reason]" value="{{ $rk === 'keluar' ? ($ref['reason'] ?? '') : '' }}" class="{{ $inp }}" @disabled($dis)>@error('referral.reason')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                        <label class="form-control flex flex-col gap-1"><span class="label-text">Hasil pemeriksaan *</span><textarea name="referral[findings]" rows="3" class="{{ $inp }}" @disabled($dis)>{{ $ref['findings'] ?? $refDefaults['findings'] }}</textarea>@error('referral.findings')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                        <label class="form-control flex flex-col gap-1"><span class="label-text">Terapi yang sudah diberikan *</span><textarea name="referral[therapy]" rows="3" class="{{ $inp }}" @disabled($dis)>{{ $ref['therapy'] ?? $refDefaults['therapy'] }}</textarea>@error('referral.therapy')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                    </div>
                    <div data-rk="internal" @if($rk !== 'internal') hidden @endif class="grid gap-2 sm:grid-cols-2">
                        <label class="form-control flex flex-col gap-1"><span class="label-text">Poli tujuan *</span><select name="referral[target_poli]" class="{{ $inp }}" @disabled($dis)><option value="">Pilih poli</option>@foreach(\App\Core\Outlet\CurrentOutlet::polis() as $k => $l)@if($k !== $visit->poli && $k !== 'igd')<option value="{{ $k }}" @selected(($ref['target_poli'] ?? '') === $k)>{{ $l }}</option>@endif @endforeach</select>@error('referral.target_poli')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                        <label class="form-control flex flex-col gap-1"><span class="label-text">Alasan rujuk *</span><input name="referral[internal_reason]" value="{{ $rk === 'internal' ? ($ref['reason'] ?? '') : '' }}" class="{{ $inp }}" @disabled($dis)>@error('referral.reason')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                    </div>
                </fieldset>
                @endunless
            </div>
            <div>
                <label for="dx-primary" class="block mb-1 font-medium">Diagnosis utama (ICD-10) <span class="text-error">*</span></label>
                <input id="dx-primary" name="dx_primary" list="icd10-list" value="{{ $dxPrimary }}" autocomplete="off" placeholder="Ketik kode atau nama, mis. J06 atau ISPA" class="w-full border rounded-lg px-3 py-2 @error('dx_primary') input-error @enderror @error('diagnoses') input-error @enderror">
                @error('diagnoses')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
                @error('dx_primary')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="dx-extra-input" class="block mb-1 font-medium">Diagnosis tambahan (opsional)</label>
                <div class="flex gap-2">
                    <input id="dx-extra-input" list="icd10-list" autocomplete="off" placeholder="Mis. I10 hipertensi" class="flex-1 border rounded-lg px-3 py-2">
                    <button type="button" id="dx-extra-add" class="btn btn-sm h-auto">+ Tambah</button>
                </div>
                <div id="dx-extra-list" class="mt-2 flex flex-wrap gap-2">
                    @foreach($dxExtra as $e)<span class="badge badge-lg gap-1 bg-base-200 border-0">{{ $e }}<input type="hidden" name="dx_extra[]" value="{{ $e }}"><button type="button" class="opacity-60 hover:opacity-100" data-remove aria-label="Hapus {{ $e }}">✕</button></span>@endforeach
                </div>
                @error('dx_extra')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <div class="mb-1 font-medium">Tindakan <span class="text-error">*</span> <span class="font-normal text-base-content/60">(masuk tagihan · jasa medis petugas)</span></div>
                @error('procedures')<p class="mb-1 text-xs text-error">{{ $message }}</p>@enderror
                @php $tfById = $tariffs->keyBy('id'); $prPicked = $prRows->pluck('tariff_id')->map(fn ($x) => (string) $x)->all(); @endphp
                @unless($locked)
                <label for="pr-select" class="sr-only">Tambah tindakan</label>
                <select id="pr-select" class="select select-bordered w-full">
                    <option value="">+ Pilih tindakan…</option>
                    @foreach(['konsultasi' => 'Konsultasi', 'tindakan' => 'Tindakan'] as $cat => $catLabel)
                        @php $group = $tariffs->where('category', $cat); @endphp
                        @if($group->isNotEmpty())<optgroup label="{{ $catLabel }}">@foreach($group as $tf)<option value="{{ $tf->id }}" data-name="{{ $tf->name }}" data-price="{{ number_format($tf->price, 0, ',', '.') }}" @disabled(in_array((string) $tf->id, $prPicked, true))>{{ $tf->name }} · Rp {{ number_format($tf->price, 0, ',', '.') }}</option>@endforeach</optgroup>@endif
                    @endforeach
                </select>
                @endunless
                <div id="pr-list" class="mt-2 flex flex-wrap gap-2">
                    @foreach($prRows as $i => $p)
                        @php $tf = $tfById[$p['tariff_id']] ?? null; @endphp
                        <span class="badge badge-lg h-auto gap-1.5 border-0 bg-base-200 py-1" data-pr-row data-tariff="{{ $p['tariff_id'] }}">{{ $tf?->name ?? 'Tindakan' }} · Rp {{ $tf ? number_format($tf->price, 0, ',', '.') : '-' }}<input type="hidden" name="procedures[{{ $i }}][tariff_id]" value="{{ $p['tariff_id'] }}"><span class="text-base-content/60">×</span><input type="number" min="1" max="99" name="procedures[{{ $i }}][qty]" value="{{ $p['qty'] ?? 1 }}" class="w-12 rounded border border-base-300 bg-base-100 px-1 text-center" aria-label="Jumlah {{ $tf?->name }}">@unless($locked)<button type="button" class="opacity-60 hover:opacity-100" data-remove aria-label="Hapus tindakan {{ $tf?->name }}">✕</button>@endunless</span>
                    @endforeach
                </div>
                <p id="pr-empty" class="mt-1 text-base-content/60" @if($prRows->isNotEmpty()) hidden @endif>Belum ada tindakan.</p>
                <p class="mt-1 text-xs text-base-content/60">Pelaksana: <strong>{{ $c->procedures[0]['performer_name'] ?? auth()->user()->name }}</strong> (otomatis, tidak bisa diubah)</p>
            </div>
        </div>
        <script>
        (() => {
            const extraIn = document.getElementById('dx-extra-input'), extraList = document.getElementById('dx-extra-list');
            const addExtra = () => {
                const v = extraIn.value.trim(); if (!v) return;
                const chip = document.createElement('span'); chip.className = 'badge badge-lg gap-1 bg-base-200 border-0';
                chip.append(v); const h = document.createElement('input'); h.type = 'hidden'; h.name = 'dx_extra[]'; h.value = v; chip.append(h);
                const b = document.createElement('button'); b.type = 'button'; b.className = 'opacity-60 hover:opacity-100'; b.dataset.remove = ''; b.textContent = '✕'; b.setAttribute('aria-label', 'Hapus ' + v); chip.append(b);
                extraList.append(chip); extraIn.value = ''; extraIn.focus();
            };
            document.getElementById('dx-extra-add').addEventListener('click', addExtra);
            extraIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); addExtra(); } });
            const prList = document.getElementById('pr-list'), prEmpty = document.getElementById('pr-empty'), prSel = document.getElementById('pr-select');
            let prIdx = {{ $prRows->count() }};
            const syncEmpty = () => { prEmpty.hidden = !!prList.querySelector('[data-pr-row]'); };
            const escH = (t) => String(t).replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            prSel?.addEventListener('change', () => {
                const opt = prSel.selectedOptions[0]; if (!opt?.value) return;
                const i = prIdx++, name = escH(opt.dataset.name);
                prList.insertAdjacentHTML('beforeend', `<span class="badge badge-lg h-auto gap-1.5 border-0 bg-base-200 py-1" data-pr-row data-tariff="${escH(opt.value)}">${name} · Rp ${opt.dataset.price}<input type="hidden" name="procedures[${i}][tariff_id]" value="${escH(opt.value)}"><span class="text-base-content/60">×</span><input type="number" min="1" max="99" name="procedures[${i}][qty]" value="1" class="w-12 rounded border border-base-300 bg-base-100 px-1 text-center" aria-label="Jumlah ${name}"><button type="button" class="opacity-60 hover:opacity-100" data-remove aria-label="Hapus tindakan ${name}">✕</button></span>`);
                opt.disabled = true; prSel.value = ''; syncEmpty();
            });
            document.addEventListener('click', (e) => {
                const rm = e.target.closest('[data-remove]'); if (!rm) return;
                const row = rm.closest('[data-pr-row]');
                if (row) { const opt = prSel?.querySelector(`option[value="${row.dataset.tariff}"]`); if (opt) opt.disabled = false; }
                rm.closest('form')?.dispatchEvent(new Event('input', {bubbles: true}));
                (row || rm.closest('.badge')).remove(); syncEmpty();
            });
        })();
        </script>
        @if($labTests->isNotEmpty() || $radExams->isNotEmpty())
        <div data-section class="bg-base-100 rounded-xl shadow p-4 text-sm">
            <h2 class="font-semibold mb-2">Order penunjang</h2>
            @php
                $o = old('orders', $c->orders ?? []);
                $picked = collect([['lab', 'Lab', $labTests], ['rad', 'Radiologi', $radExams]])->flatMap(fn ($g) => $g[2]->whereIn('id', $o[$g[0]] ?? [])->map(fn ($t) => ['type' => $g[0], 'kind' => $g[1], 'id' => $t->id, 'name' => $t->name, 'price' => $t->price]));
            @endphp
            @unless($locked)
            <label for="order-select" class="sr-only">Tambah order lab atau radiologi</label>
            <select id="order-select" class="select select-bordered w-full">
                <option value="">+ Pilih pemeriksaan lab / radiologi…</option>
                @foreach([['lab', 'Laboratorium', $labTests], ['rad', 'Radiologi', $radExams]] as [$type, $label, $list])
                    @if($list->isNotEmpty())<optgroup label="{{ $label }}">@foreach($list as $t)<option value="{{ $type }}|{{ $t->id }}" data-name="{{ $t->name }}" data-kind="{{ $type === 'lab' ? 'Lab' : 'Radiologi' }}" data-price="{{ number_format($t->price, 0, ',', '.') }}" @disabled(in_array($t->id, $o[$type] ?? []))>{{ $t->name }} · Rp {{ number_format($t->price, 0, ',', '.') }}</option>@endforeach</optgroup>@endif
                @endforeach
            </select>
            @endunless
            <div id="order-list" class="mt-2 flex flex-wrap gap-2">
                @foreach($picked as $p)<span class="badge badge-lg gap-1 border-0 bg-base-200" data-order="{{ $p['type'] }}|{{ $p['id'] }}"><span class="text-base-content/60">{{ $p['kind'] }}</span> {{ $p['name'] }} · Rp {{ number_format($p['price'], 0, ',', '.') }}<input type="hidden" name="orders[{{ $p['type'] }}][]" value="{{ $p['id'] }}">@unless($locked)<button type="button" class="opacity-60 hover:opacity-100" data-order-remove aria-label="Hapus order {{ $p['name'] }}">✕</button>@endunless</span>@endforeach
            </div>
            <p id="order-empty" class="mt-1 text-base-content/60" @if($picked->isNotEmpty()) hidden @endif>Belum ada order penunjang.</p>
        </div>
        @endif
        <div data-section class="bg-base-100 rounded-xl shadow p-4 text-sm">
            <h2 class="font-semibold mb-3">Resep</h2>
            <datalist id="drug-list">@foreach($drugs as $d)<option value="{{ $d->name }}" data-id="{{ $d->id }}" data-unit="{{ $d->unit }}"></option>@endforeach</datalist>
            @unless($locked)
            <div class="join mb-3" role="tablist" aria-label="Jenis resep">
                <button type="button" class="btn btn-sm join-item btn-active" data-rx-mode="jadi" aria-pressed="true">Obat jadi</button>
                <button type="button" class="btn btn-sm join-item" data-rx-mode="racikan" aria-pressed="false">Racikan</button>
            </div>
            <div id="rx-form-jadi" class="grid grid-cols-1 gap-2 md:grid-cols-[minmax(0,2fr)_6rem_minmax(0,1.5fr)_auto] md:items-start">
                <div><label for="rx-drug" class="mb-1 block text-xs text-base-content/65">Obat <span class="text-error">*</span></label><input id="rx-drug" list="drug-list" autocomplete="off" placeholder="Cari nama obat, mis. Amoxicillin 500mg Kaplet" class="w-full border rounded-lg px-3 py-2"><p class="mt-1 text-xs text-error" data-rx-err="drug" hidden></p></div>
                <div><label for="rx-qty" class="mb-1 block text-xs text-base-content/65">Jumlah <span class="text-error">*</span></label><input id="rx-qty" type="number" min="1" step="1" class="w-full border rounded-lg px-3 py-2"><p class="mt-1 text-xs text-base-content/60" id="rx-unit"></p><p class="mt-1 text-xs text-error" data-rx-err="qty" hidden></p></div>
                <div><label for="rx-instr" class="mb-1 block text-xs text-base-content/65">Aturan pakai <span class="text-error">*</span></label><input id="rx-instr" maxlength="100" placeholder="Mis. 3 x 1 sesudah makan" class="w-full border rounded-lg px-3 py-2"><p class="mt-1 text-xs text-error" data-rx-err="instr" hidden></p></div>
                <div class="md:pt-5"><button type="button" id="rx-add" class="btn btn-outline w-full md:w-auto">+ Tambah</button></div>
            </div>
            @endunless
            {{-- Spec Farmasi Klinik 10: racikan diracik petugas farmasi; stok berkurang per komponen; biaya racik per racikan. --}}
            <div id="rx-form-racikan" @if(! $cps) hidden @endif class="mt-3 space-y-3" data-compounds>
                @foreach(range(0, max(1, count($cps) - 1)) as $ci)
                    @php $cp = $cps[$ci] ?? []; @endphp
                    <fieldset class="rounded-lg border border-base-300 p-3" @disabled($locked)><legend class="px-1 font-medium">Racikan {{ $ci + 1 }}</legend>
                        <div class="grid gap-2 md:grid-cols-4">
                            <label class="form-control flex flex-col gap-1"><span class="label-text">Nama racikan</span><input name="compounds[{{ $ci }}][name]" value="{{ $cp['name'] ?? '' }}" placeholder="Mis. Puyer batuk" class="border rounded-lg px-3 py-2 w-full"></label>
                            <label class="form-control flex flex-col gap-1"><span class="label-text">Bentuk sediaan</span><input name="compounds[{{ $ci }}][form]" value="{{ $cp['form'] ?? '' }}" placeholder="bungkus / kapsul" class="border rounded-lg px-3 py-2 w-full"></label>
                            <label class="form-control flex flex-col gap-1"><span class="label-text">Jumlah racikan</span><input type="number" min="1" name="compounds[{{ $ci }}][count]" value="{{ $cp['count'] ?? '' }}" class="border rounded-lg px-3 py-2 w-full"></label>
                            <label class="form-control flex flex-col gap-1"><span class="label-text">Aturan pakai</span><input name="compounds[{{ $ci }}][instruction]" value="{{ $cp['instruction'] ?? '' }}" placeholder="3 x 1 bungkus" class="border rounded-lg px-3 py-2 w-full"></label>
                        </div>
                        <div class="mt-2 grid gap-2 md:grid-cols-2">
                            @foreach(range(0, 3) as $k)
                                @php $x = $cp['components'][$k] ?? []; @endphp
                                <div class="flex gap-2"><select name="compounds[{{ $ci }}][components][{{ $k }}][item_id]" aria-label="Komponen {{ $k + 1 }}" class="border rounded-lg px-2 py-2 flex-1"><option value="">Komponen {{ $k + 1 }}</option>@foreach($drugs as $dr)<option value="{{ $dr->id }}" @selected(($x['item_id'] ?? '') === $dr->id)>{{ $dr->name }}</option>@endforeach</select>
                                    <input type="number" step="0.25" min="0" name="compounds[{{ $ci }}][components][{{ $k }}][qty]" value="{{ $x['qty'] ?? '' }}" placeholder="per racikan" aria-label="Jumlah per racikan komponen {{ $k + 1 }}" class="w-28 border rounded-lg px-2 py-2"></div>
                            @endforeach
                        </div>
                        @foreach($errors->getMessages() as $k => $msgs)@if(str_starts_with($k, "compounds.$ci."))<p class="mt-1 text-xs text-error">{{ $msgs[0] }}</p>@endif @endforeach
                    </fieldset>
                @endforeach
            </div>
            @error('prescriptions')<p class="mt-2 text-xs text-error">{{ $message }}</p>@enderror
            @foreach($errors->getMessages() as $k => $msgs)@if(str_starts_with($k, 'prescriptions.'))<p class="mt-2 text-xs text-error">{{ $msgs[0] }}</p>@endif @endforeach
            <div class="mt-3 overflow-x-auto"><table class="table table-sm">
                <thead><tr><th class="w-8">#</th><th>Obat</th><th class="w-24">Jumlah</th><th>Aturan pakai</th>@unless($locked)<th class="w-10"></th>@endunless</tr></thead>
                <tbody id="rx-body">
                    @foreach($rx as $i => $r)
                        <tr data-rx-row><td class="text-base-content/60" data-rx-no>{{ $i + 1 }}</td><td>{{ $r['drug_name'] }}<input type="hidden" name="prescriptions[{{ $i }}][drug_name]" value="{{ $r['drug_name'] }}"><input type="hidden" name="prescriptions[{{ $i }}][item_id]" value="{{ $r['item_id'] ?? '' }}"></td>
                            <td>@if($locked){{ $r['qty'] ?? '' }} {{ $r['unit'] ?? '' }}@else<input type="number" min="1" name="prescriptions[{{ $i }}][qty]" value="{{ $r['qty'] ?? 1 }}" class="w-20 border rounded px-2 py-1" aria-label="Jumlah {{ $r['drug_name'] }}">@endif<input type="hidden" name="prescriptions[{{ $i }}][unit]" value="{{ $r['unit'] ?? '' }}"></td>
                            <td>{{ $r['instruction'] ?? ($r['dosage'] ?? '') }}<input type="hidden" name="prescriptions[{{ $i }}][instruction]" value="{{ $r['instruction'] ?? ($r['dosage'] ?? '') }}"></td>
                            @unless($locked)<td><button type="button" class="btn btn-ghost btn-xs" data-rx-remove aria-label="Hapus {{ $r['drug_name'] }}">✕</button></td>@endunless</tr>
                    @endforeach
                    <tr id="rx-empty" @if(count($rx)) hidden @endif><td colspan="5" class="text-base-content/60">Belum ada obat di resep.</td></tr>
                </tbody>
            </table></div>
            <p class="mt-2 text-xs text-base-content/65">Stok dicek kasir; obat disiapkan farmasi setelah tagihan lunas.</p>
        </div>
    </fieldset>
    @if(($er ?? null) && ! $locked)
        @php $dsel = old('disposition'); $dv = old('dispo', []); @endphp
        <fieldset class="rounded-xl bg-base-100 p-4 shadow" data-disposition>
            <legend class="px-1 font-semibold">Disposisi IGD</legend>
            <label class="form-control flex flex-col gap-1 max-w-sm"><span class="label-text">Disposisi</span>
                <select name="disposition" class="select select-bordered w-full" onchange="document.querySelectorAll('[data-dispo]').forEach(e => e.hidden = e.dataset.dispo !== this.value)">
                    <option value="">Pilih disposisi…</option>
                    @foreach(\App\Models\ErCase::DISPOSITION as $k => $l)<option value="{{ $k }}" @selected($dsel === $k)>{{ $l }}</option>@endforeach
                </select></label>
            @error('disposition')<p class="mt-1 text-sm text-error">{{ $message }}</p>@enderror
            <div class="mt-3 grid gap-3 md:grid-cols-2">
                <div data-dispo="pulang" @if($dsel !== 'pulang') hidden @endif><label class="form-control flex flex-col gap-1"><span class="label-text">Kondisi saat pulang</span><input name="dispo[condition]" value="{{ $dv['condition'] ?? '' }}" class="input input-bordered w-full"></label></div>
                <div data-dispo="ranap" @if($dsel !== 'ranap') hidden @endif class="space-y-2"><label class="form-control flex flex-col gap-1"><span class="label-text">Alasan rawat inap</span><input name="dispo[reason]" value="{{ $dsel === 'ranap' ? ($dv['reason'] ?? '') : '' }}" class="input input-bordered w-full" @disabled($dsel && $dsel !== 'ranap')></label>
                    <label class="form-control flex flex-col gap-1"><span class="label-text">Kelas kamar yang diminta</span><select name="dispo[room_class]" class="select select-bordered w-full"><option value="">Pilih kelas…</option>@foreach($roomClasses as $k => $l)<option value="{{ $k }}" @selected(($dv['room_class'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></label></div>
                <div data-dispo="dirujuk" @if($dsel !== 'dirujuk') hidden @endif class="space-y-2"><label class="form-control flex flex-col gap-1"><span class="label-text">RS tujuan</span><input name="dispo[hospital]" value="{{ $dv['hospital'] ?? '' }}" class="input input-bordered w-full"></label>
                    <label class="form-control flex flex-col gap-1"><span class="label-text">Alasan rujukan</span><input name="dispo[reason]" value="{{ $dsel === 'dirujuk' ? ($dv['reason'] ?? '') : '' }}" class="input input-bordered w-full" @disabled($dsel !== 'dirujuk')></label></div>
                <div data-dispo="meninggal" @if($dsel !== 'meninggal') hidden @endif class="space-y-2"><label class="form-control flex flex-col gap-1"><span class="label-text">Waktu meninggal</span><input type="datetime-local" name="dispo[time_of_death]" value="{{ $dv['time_of_death'] ?? '' }}" class="input input-bordered w-full"></label>
                    <label class="form-control flex flex-col gap-1"><span class="label-text">Sebab meninggal</span><input name="dispo[cause]" value="{{ $dv['cause'] ?? '' }}" class="input input-bordered w-full"></label></div>
                <div data-dispo="aps" @if($dsel !== 'aps') hidden @endif class="space-y-2"><label class="form-control flex flex-col gap-1"><span class="label-text">Alasan pulang paksa</span><input name="dispo[reason]" value="{{ $dsel === 'aps' ? ($dv['reason'] ?? '') : '' }}" class="input input-bordered w-full" @disabled($dsel !== 'aps')></label>
                    <label class="form-control flex flex-col gap-1"><span class="label-text">Nama penanggung jawab</span><input name="dispo[responsible]" value="{{ $dv['responsible'] ?? '' }}" class="input input-bordered w-full"></label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="dispo[signed]" value="1" class="checkbox checkbox-sm" @checked(! empty($dv['signed']))> Pernyataan menolak tindakan sudah ditandatangani</label></div>
            </div>
            @foreach($errors->getMessages() as $k => $msgs)@if(str_starts_with($k, 'dispo.'))<p class="mt-1 text-sm text-error">{{ $msgs[0] }}</p>@endif @endforeach
        </fieldset>
        <script>
            // Hanya isian disposisi terpilih yang dikirim (beberapa disposisi memakai nama field yang sama).
            document.querySelector('[name=disposition]').addEventListener('change', function () {
                document.querySelectorAll('[data-dispo]').forEach(b => b.querySelectorAll('input,select').forEach(i => i.disabled = b.dataset.dispo !== this.value));
            });
            document.querySelectorAll('[data-dispo]').forEach(b => b.querySelectorAll('input,select').forEach(i => i.disabled = b.dataset.dispo !== document.querySelector('[name=disposition]').value));
        </script>
        <div class="sticky bottom-0 flex flex-wrap justify-end gap-2 border-t border-base-300 bg-base-100/95 py-3">
            <button class="btn btn-outline">Simpan Draf</button>
            <button formaction="{{ route('emr.finalize', $visit) }}" class="btn btn-error" onclick="return confirm('Tetapkan disposisi? Rekam medis akan terkunci.')">Tetapkan Disposisi</button>
        </div>
    @elseif(! $locked)
        <fieldset class="rounded-xl bg-base-100 p-4 shadow" data-admit>
            <legend class="px-1 font-semibold">Rawat Inap</legend>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="admit" value="1" class="checkbox checkbox-sm" @checked(old('admit'))> Pasien perlu rawat inap (buat Permintaan Kamar saat Selesai Periksa)</label>
            <div class="mt-2 grid gap-3 md:grid-cols-2">
                <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Kelas kamar yang diminta</span><select name="admit_class" class="select select-bordered select-sm w-full"><option value="">Pilih kelas…</option>@foreach(\App\Core\Inpatient\InpatientService::classes() as $k => $l)<option value="{{ $k }}" @selected(old('admit_class') === $k)>{{ $l }}</option>@endforeach</select></label>
                <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Alasan rawat / diagnosa awal</span><input name="admit_reason" value="{{ old('admit_reason') }}" class="input input-bordered input-sm w-full"></label>
            </div>
        </fieldset>
        <div class="sticky bottom-0 flex flex-wrap justify-end gap-2 border-t border-base-300 bg-base-100/95 py-3">
            <button class="btn btn-outline">Simpan Draf</button>
            <button type="button" class="btn btn-primary" onclick="emrFinishDialog()">Selesai Periksa</button>
        </div>
        <dialog id="finish-dialog" class="modal modal-bottom sm:modal-middle"><div class="modal-box">
            <h2 class="text-lg font-semibold">Selesai periksa {{ $visit->queue_code }}?</h2>
            <p class="mt-2 text-sm">Rekam medis akan <strong>terkunci</strong>. Koreksi setelahnya hanya lewat Tambah Catatan hari ini.</p>
            <p class="mt-2 text-sm">Tujuan pasien: <strong id="finish-dest"></strong></p>
            <div class="modal-action"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">Kembali</button><button formaction="{{ route('emr.finalize', $visit) }}" class="btn btn-primary">Ya, selesai periksa</button></div>
        </div></dialog>
    @endif
</form>

@if($locked)
    <div class="bg-base-100 rounded-xl shadow p-4 mt-4 text-sm">
        <h2 class="font-semibold mb-2">Catatan tambahan (addendum)</h2>
        @forelse($c->addenda ?? [] as $a)
            <div class="border-t py-2"><div class="text-xs text-base-content/65">{{ \Illuminate\Support\Carbon::parse($a['at'])->format('d M Y H.i') }} · {{ $a['by_name'] }}</div><div class="whitespace-pre-line">{{ $a['text'] }}</div></div>
        @empty<p class="text-base-content/60">Belum ada catatan tambahan.</p>@endforelse
        @error('addendum')<p class="mt-2 text-error">{{ $message }}</p>@enderror
        @if($canAddendum)
            <form method="POST" action="{{ route('emr.addendum', $visit) }}" class="mt-3 space-y-2">@csrf
                <label for="addendum-text" class="block font-medium">Tambah Catatan</label>
                <textarea id="addendum-text" name="text" rows="2" class="w-full border rounded-lg px-3 py-2" placeholder="Koreksi atau catatan tambahan. Isi lama tetap tersimpan.">{{ old('text') }}</textarea>
                @if($referralRow && $referralRow->kind === 'keluar')
                    <details class="rounded-lg border border-base-300 p-2"><summary class="cursor-pointer font-medium">Koreksi rujukan (surat dicetak ulang bertanda Revisi)</summary>
                        <p class="my-1 text-xs text-base-content/65">Isi hanya bagian yang dikoreksi. Versi lama tetap tersimpan dan tidak berlaku.</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <select name="referral_fix[facility_id]" aria-label="Faskes tujuan" class="border rounded-lg px-3 py-2"><option value="">Faskes tujuan (tetap)</option>@foreach($facilities as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select>
                            <select name="referral_fix[specialty]" aria-label="Poli tujuan" class="border rounded-lg px-3 py-2"><option value="">Poli/spesialis (tetap)</option>@foreach(config('erp.referral_specialties') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                            <input name="referral_fix[dx]" list="icd10-list" placeholder="Diagnosa ICD-10 (tetap)" aria-label="Diagnosa" class="border rounded-lg px-3 py-2">
                            <select name="referral_fix[urgency]" aria-label="Kegawatan" class="border rounded-lg px-3 py-2"><option value="">Kegawatan (tetap)</option>@foreach(\App\Models\Referral::URGENCY as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                            <input name="referral_fix[reason]" placeholder="Alasan rujuk (tetap)" aria-label="Alasan rujuk" class="border rounded-lg px-3 py-2 sm:col-span-2">
                        </div></details>
                @endif
                <button class="btn btn-sm btn-outline">Simpan catatan</button>
            </form>
        @endif
    </div>
@endif

@if($results->isNotEmpty())
    <div data-section class="bg-base-100 rounded-xl shadow p-4 mt-4 text-sm"><h2 class="font-semibold mb-2">Hasil penunjang</h2>@foreach($results as $r)<div class="border-t py-1.5"><span class="text-base-content/65">{{ $r['kind'] }}:</span> {{ $r['name'] }} · @if($r['final'])<strong>{{ $r['text'] }}</strong>@if($r['flag']) <span class="badge badge-sm {{ $r['flag'] === 'kritis' ? 'badge-error' : ($r['flag'] === 'normal' ? 'badge-ghost' : 'badge-warning') }}">{{ \App\Core\Support\LabStatus::FLAGS[$r['flag']] }}</span>@endif @if($r['ref'])<span class="text-xs text-base-content/60">(rujukan {{ $r['ref'] }})</span>@endif @if($r['corrected'])<span class="badge badge-sm badge-info">Dikoreksi</span>@endif @else<span class="text-base-content/65">{{ $r['status'] }}</span>@endif</div>@endforeach</div>
@endif

<div data-section class="bg-base-100 rounded-xl shadow p-4 mt-4 text-sm">
    <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Riwayat</h2><a class="link text-sm" target="_blank" href="{{ route('emr.records.patient', $visit->patient) }}">Lihat semua riwayat</a></div>
    @forelse($history as $e)
        <details class="border-t py-1.5"><summary class="cursor-pointer">{{ $e['date']->format('d/m/Y') }} · {{ $e['doctor'] }} · {{ \Illuminate\Support\Str::limit($e['complaint'], 60) }} · <strong>{{ $e['dx_primary'] ?? '—' }}</strong>
            @if($e['drugs']->isNotEmpty()) · {{ $e['drugs']->map(fn ($d) => $d['given'] ?: $d['name'])->join(', ') }}@endif
            @foreach(array_intersect($e['flags'], ['Dirujuk', 'Ada hasil lab', 'Dikoreksi']) as $f) <span class="badge badge-sm badge-ghost">{{ $f }}</span>@endforeach
            @foreach($e['results']->where('final', true) as $hr)<div class="pl-4 text-xs text-base-content/70">{{ $hr['kind'] }} {{ $hr['name'] }}: {{ $hr['text'] }}@if($hr['flag']) ({{ \App\Core\Support\LabStatus::FLAGS[$hr['flag']] }})@endif @if($hr['corrected'])· Dikoreksi @endif</div>@endforeach
        </summary><div class="mt-2 pl-4">@include('emr::records._detail')</div></details>
    @empty<p class="text-base-content/65">Belum ada riwayat kunjungan.</p>@endforelse
</div>
@unless($locked)
<script>
(() => {
    const form = document.getElementById('emr-form'), status = document.getElementById('save-status');
    // Simpan otomatis setiap pindah bagian (Spec Halaman Dokter bagian 10).
    let dirty = false, saving = false;
    form.addEventListener('input', () => { dirty = true; });
    const autosave = async () => {
        if (!dirty || saving) return; saving = true; dirty = false; status.textContent = 'Menyimpan…'; status.className = 'mt-1 text-xs text-base-content/65';
        try {
            const r = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            const j = await r.json().catch(() => ({}));
            if (r.ok) { status.textContent = 'Tersimpan ' + j.saved_at; }
            else { dirty = true; status.className = 'mt-1 text-xs text-error'; status.textContent = j.errors ? Object.values(j.errors).flat()[0] : 'Gagal menyimpan. Isian belum tersimpan, jangan tutup halaman.'; }
        } catch (_) { dirty = true; status.className = 'mt-1 text-xs text-error'; status.textContent = 'Gagal menyimpan. Isian belum tersimpan, jangan tutup halaman.'; }
        saving = false;
    };
    document.querySelectorAll('[data-section]').forEach((sec) => sec.addEventListener('focusout', (e) => { if (!sec.contains(e.relatedTarget)) autosave(); }));
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); } });
    form.addEventListener('submit', () => { dirty = false; });

    // Form resep (Spec Halaman Dokter 5.2 "Bagian Resep"): validasi saat + Tambah, baris masuk tabel, form dikosongkan.
    const allergies = @json(collect(preg_split('/[,;\/\n]+/', (string) $visit->patient->allergies))->map(fn ($a) => trim($a))->filter(fn ($a) => mb_strlen($a) >= 3)->values());
    const drugs = [...document.querySelectorAll('#drug-list option')].map((o) => ({name: o.value, id: o.dataset.id, unit: o.dataset.unit}));
    const $ = (id) => document.getElementById(id), body = $('rx-body');
    document.querySelectorAll('[data-rx-mode]').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('[data-rx-mode]').forEach((x) => { const on = x === b; x.classList.toggle('btn-active', on); x.setAttribute('aria-pressed', on); });
        $('rx-form-jadi').hidden = b.dataset.rxMode !== 'jadi'; $('rx-form-racikan').hidden = b.dataset.rxMode !== 'racikan';
    }));
    const findDrug = (v) => drugs.find((d) => d.name.toLowerCase() === v.trim().toLowerCase());
    $('rx-drug').addEventListener('input', () => { const d = findDrug($('rx-drug').value); $('rx-unit').textContent = d?.unit ? 'Satuan: ' + d.unit : ''; });
    const err = (k, msg) => { const el = document.querySelector(`[data-rx-err="${k}"]`); el.textContent = msg || ''; el.hidden = !msg; };
    const renumber = () => { const rows = body.querySelectorAll('[data-rx-row]'); rows.forEach((r, i) => { r.querySelector('[data-rx-no]').textContent = i + 1; }); $('rx-empty').hidden = rows.length > 0; };
    let rxIdx = {{ count($rx) }};
    const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    $('rx-add').addEventListener('click', () => {
        const drug = findDrug($('rx-drug').value), qty = parseInt($('rx-qty').value, 10), instr = $('rx-instr').value.trim();
        let ok = true;
        err('drug'); err('qty'); err('instr');
        if (!drug) { err('drug', 'Pilih obat dulu.'); ok = false; }
        if (!qty || qty < 1) { err('qty', 'Isi jumlah minimal 1.'); ok = false; }
        if (!instr) { err('instr', 'Isi aturan pakai.'); ok = false; }
        if (drug) {
            const hit = allergies.find((a) => drug.name.toLowerCase().includes(a.toLowerCase().replace(/^(alergi|obat)\s+/, '')));
            if (hit) { err('drug', `Pasien alergi terhadap ${hit}. Obat ${drug.name} tidak bisa diresepkan. Pilih obat lain.`); ok = false; }
            else if ([...body.querySelectorAll('input[name$="[drug_name]"]')].some((i) => i.value.toLowerCase() === drug.name.toLowerCase())) { err('drug', 'Obat ini sudah ada di resep. Ubah jumlahnya di tabel.'); ok = false; }
        }
        if (!ok) return;
        const i = rxIdx++, n = `prescriptions[${i}]`;
        $('rx-empty').insertAdjacentHTML('beforebegin', `<tr data-rx-row><td class="text-base-content/60" data-rx-no></td><td>${esc(drug.name)}<input type="hidden" name="${n}[drug_name]" value="${esc(drug.name)}"><input type="hidden" name="${n}[item_id]" value="${esc(drug.id)}"></td><td><input type="number" min="1" name="${n}[qty]" value="${qty}" class="w-20 border rounded px-2 py-1" aria-label="Jumlah ${esc(drug.name)}"><input type="hidden" name="${n}[unit]" value="${esc(drug.unit || '')}"></td><td>${esc(instr)}<input type="hidden" name="${n}[instruction]" value="${esc(instr)}"></td><td><button type="button" class="btn btn-ghost btn-xs" data-rx-remove aria-label="Hapus ${esc(drug.name)}">✕</button></td></tr>`);
        renumber(); dirty = true; autosave();
        $('rx-drug').value = ''; $('rx-qty').value = ''; $('rx-instr').value = ''; $('rx-unit').textContent = ''; $('rx-drug').focus();
    });
    $('rx-form-jadi').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); $('rx-add').click(); } });
    body.addEventListener('click', (e) => { const b = e.target.closest('[data-rx-remove]'); if (b) { b.closest('tr').remove(); renumber(); dirty = true; autosave(); } });

    // Order penunjang: pilih dari dropdown → jadi label; opsi yang sudah dipilih dinonaktifkan.
    const orderSel = document.getElementById('order-select'), orderList = document.getElementById('order-list'), orderEmpty = document.getElementById('order-empty');
    const orderSync = () => { if (orderEmpty) orderEmpty.hidden = !!orderList.children.length; };
    orderSel?.addEventListener('change', () => {
        const opt = orderSel.selectedOptions[0]; if (!opt?.value) return;
        const [type, id] = opt.value.split('|');
        orderList.insertAdjacentHTML('beforeend', `<span class="badge badge-lg gap-1 border-0 bg-base-200" data-order="${opt.value}"><span class="text-base-content/60">${opt.dataset.kind}</span> ${esc(opt.dataset.name)} · Rp ${opt.dataset.price}<input type="hidden" name="orders[${type}][]" value="${esc(id)}"><button type="button" class="opacity-60 hover:opacity-100" data-order-remove aria-label="Hapus order ${esc(opt.dataset.name)}">✕</button></span>`);
        opt.disabled = true; orderSel.value = ''; orderSync(); dirty = true; autosave();
    });
    orderList?.addEventListener('click', (e) => {
        const b = e.target.closest('[data-order-remove]'); if (!b) return;
        const chip = b.closest('[data-order]'); const opt = orderSel?.querySelector(`option[value="${chip.dataset.order}"]`); if (opt) opt.disabled = false;
        chip.remove(); orderSync(); dirty = true; autosave();
    });

    const payer = @json($visit->payer_type);
    window.emrFinishDialog = () => {
        const orders = form.querySelectorAll('input[name^="orders["]').length;
        document.getElementById('finish-dest').textContent = !orders ? 'Kasir & farmasi' : (payer === 'umum' ? 'Kasir (bayar penunjang) → Lab & radiologi' : 'Lab & radiologi');
        document.getElementById('finish-dialog').showModal();
    };
})();
</script>
@endunless
@endsection
