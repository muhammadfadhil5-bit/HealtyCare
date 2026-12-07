@extends('layouts.app')
@section('title', 'Triase '.$entry->queue_code)
@section('content')
<a href="{{ route('triage.index') }}" class="link link-primary text-sm">← Antrian triase</a>
<div class="mt-2 mb-4 flex flex-wrap items-start justify-between gap-3">
    <div>
        <h1>Triase {{ $visit->patient->name }}</h1>
        <p class="text-sm text-base-content/70">{{ $visit->patient->mrn }} · {{ $polis[$visit->poli] ?? $visit->poli }} · {{ $visit->patient->sex === 'L' ? 'Laki-laki' : 'Perempuan' }}, {{ $visit->patient->birth_date?->age }} th
            @if($visit->patient->allergies) · <span class="text-error font-medium">Alergi: {{ $visit->patient->allergies }}</span>@endif</p>
    </div>
    <div class="font-mono text-4xl font-bold">{{ $entry->queue_code }}</div>
</div>
@if($errors->any())<div class="alert alert-error mb-4" role="alert"><div><div class="font-semibold">Periksa kembali isian yang ditandai merah.</div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif
<div class="erp-panel max-w-4xl mb-4 p-4 text-sm" aria-label="Ringkasan riwayat">
    <h2 class="font-semibold mb-1">Ringkasan riwayat</h2>
    <p><span class="text-base-content/65">Alergi:</span> <span class="{{ $visit->patient->allergies ? 'text-error font-medium' : '' }}">{{ $visit->patient->allergies ?: 'Tidak ada alergi tercatat' }}</span></p>
    @if($lastVisit)
        <p><span class="text-base-content/65">Diagnosa terakhir:</span> {{ $lastVisit['dx_primary'] ?? '—' }} · {{ $lastVisit['date']->format('d/m/Y') }}</p>
        <p><span class="text-base-content/65">Obat terakhir:</span> {{ $lastVisit['drugs']->map(fn ($d) => trim(($d['given'] ?: $d['name']).' '.$d['instruction']))->join('; ') ?: '—' }}</p>
    @else<p class="text-base-content/65">Belum ada riwayat kunjungan.</p>@endif
</div>
<form method="POST" action="{{ route('triage.finish', $entry) }}" class="erp-panel max-w-4xl space-y-4 p-4 md:p-5">@csrf
    <label class="form-control"><span class="label-text">Anamnesis awal / keluhan utama <span class="text-error">* wajib</span></span>
        <textarea name="complaint" class="textarea textarea-bordered w-full @error('complaint') textarea-error @enderror" rows="2" required maxlength="500">{{ old('complaint', $visit->complaint) }}</textarea></label>
    <h2 class="erp-section-title">Tanda vital</h2>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach([
            'td' => ['TD (mmHg)', 'text', '120/80', null, null, null],
            'nadi' => ['Nadi (x/mnt)', 'number', '80', 20, 250, 1],
            'rr' => ['RR / napas (x/mnt)', 'number', '20', 5, 80, 1],
            'suhu' => ['Suhu (°C)', 'number', '36.5', 30, 45, 0.1],
            'spo2' => ['SpO₂ (%)', 'number', '98', 50, 100, 1],
            'bb' => ['BB (kg)', 'number', '60', 0.5, 300, 0.1],
            'tb' => ['TB (cm)', 'number', '165', 30, 250, 0.1],
        ] as $k => [$label, $type, $ph, $min, $max, $step])
            <label class="form-control"><span class="label-text">{{ $label }}</span>
                <input type="{{ $type }}" name="{{ $k }}" value="{{ old($k) }}" placeholder="{{ $ph }}"
                    @if($type === 'number') inputmode="decimal" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" @else pattern="\d{2,3}/\d{2,3}" title="Contoh: 120/80" @endif
                    class="input input-bordered w-full @error($k) input-error @enderror" @error($k) aria-invalid="true" autofocus @enderror>
                @error($k)<span class="mt-1 text-xs text-error">{{ $message }}</span>
                @elseif($min !== null)<span class="mt-1 text-xs text-base-content/55">Batas {{ $min }}–{{ $max }}</span>@enderror
            </label>
        @endforeach
    </div>
    <label class="form-control"><span class="label-text">Catatan perawat</span><textarea name="notes" class="textarea textarea-bordered w-full" rows="2" maxlength="500">{{ old('notes') }}</textarea></label>
    <div class="erp-form-actions">
        <a href="{{ route('triage.index') }}" class="btn btn-outline">Kembali</a>
        <button class="btn btn-primary">Selesai Triase</button>
    </div>
</form>
@endsection
