@extends('layouts.app')
@section('title', $patient->name)
@section('content')
<div class="flex items-center justify-between mb-4">
    <h1 class="text-2xl font-semibold">{{ $patient->name }} <span class="text-sm text-base-content/65">{{ $patient->mrn }}</span></h1>
    <div class="flex gap-2">
        <a href="{{ route('patients.edit', $patient) }}" class="border rounded-lg px-3 py-1.5 text-sm btn btn-outline">Ubah</a>
        <form method="POST" action="{{ route('patients.toggle', $patient) }}">@csrf<button class="border rounded-lg px-3 py-1.5 text-sm btn">{{ $patient->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
    </div>
</div>
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-1">
        <div><b>Umur:</b> {{ $patient->age }} th ({{ $patient->birth_date->format('d M Y') }}) · {{ $patient->sex === 'L' ? 'Laki-laki' : 'Perempuan' }}</div>
        <div><b>NIK:</b> {{ $patient->nik ?? '-' }} · <b>Telepon:</b> {{ $patient->phone ?? '-' }}</div>
        <div><b>Alamat:</b> {{ $patient->address ?? '-' }}</div>
        <div><b>Alergi:</b> {{ $patient->allergies ?: '-' }}</div>
        <div><b>IHS:</b> {{ $patient->ihs_number ?? 'belum ada' }}</div>
    </div>

    <div class="bg-base-100 rounded-xl shadow p-4">
        <h2 class="font-semibold mb-2">Pendaftaran Baru (walk-in)</h2>
        <form method="POST" action="{{ route('visits.store', $patient) }}" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            @csrf
            <select name="poli" class="border rounded-lg px-3 py-2">@foreach($polis as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            <x-payer-check :payers="$payers" class="col-span-1 md:col-span-2" />
            <select name="doctor_id" class="border rounded-lg px-3 py-2 col-span-1 md:col-span-2"><option value="">Dokter (opsional)</option>@foreach($doctors as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
            <input name="complaint" placeholder="Keluhan" class="border rounded-lg px-3 py-2 col-span-1 md:col-span-2">
            {{-- Spec Rujukan 5.4: rujuk balik dicatat saat mendaftar. --}}
            <label class="flex items-center gap-2 col-span-1 md:col-span-2"><input type="checkbox" name="is_back_referral" value="1" class="checkbox checkbox-sm" @checked(old('is_back_referral')) onchange="document.getElementById('back-ref').hidden = ! this.checked"> Pasien rujuk balik dari RS</label>
            <div id="back-ref" @unless(old('is_back_referral')) hidden @endunless class="col-span-1 md:col-span-2 grid gap-2 md:grid-cols-2 rounded-lg border border-base-300 p-2">
                <label class="form-control flex flex-col gap-1"><span class="label-text">Asal RS / faskes *</span><select name="back_referral[facility_id]" class="border rounded-lg px-3 py-2 w-full"><option value="">Pilih</option>@foreach(\App\Models\Entity::for('facilities')->newQuery()->where('is_active', true)->orderBy('name')->get() as $f)<option value="{{ $f->id }}" @selected(old('back_referral.facility_id') === $f->id)>{{ $f->name }}</option>@endforeach</select>@error('back_referral.facility_id')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                <label class="form-control flex flex-col gap-1"><span class="label-text">Nomor surat *</span><input name="back_referral[number]" value="{{ old('back_referral.number') }}" class="border rounded-lg px-3 py-2 w-full">@error('back_referral.number')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                <label class="form-control flex flex-col gap-1"><span class="label-text">Tanggal surat *</span><input type="date" name="back_referral[date]" value="{{ old('back_referral.date') }}" class="border rounded-lg px-3 py-2 w-full">@error('back_referral.date')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
                <label class="form-control flex flex-col gap-1"><span class="label-text">Scan surat (PDF/JPG/PNG) *</span><input type="file" name="back_referral_scan" accept=".pdf,.jpg,.jpeg,.png" class="file-input file-input-bordered file-input-sm w-full">@error('back_referral_scan')<span class="text-xs text-error">{{ $message }}</span>@enderror</label>
            </div>
            <button class="bg-primary text-base-100 rounded-lg py-2 col-span-1 md:col-span-2 btn" @disabled(! $patient->is_active)>Jadikan Kunjungan</button>
        </form>
    </div>

    <div class="bg-base-100 rounded-xl shadow p-4">
        <h2 class="font-semibold mb-2">Penjamin (boleh lebih dari satu)</h2>
        <ul class="text-sm space-y-1 mb-3">
            @forelse($patient->payers as $py)
                <li class="flex justify-between"><span>{{ $py->priority }}. {{ config("erp.payers.{$py->type}") }} {{ $py->provider_name }} · {{ $py->policy_no }} {{ $py->is_active ? '' : '(nonaktif)' }}</span>
                    <form method="POST" action="{{ route('patients.payers.toggle', $py) }}">@csrf<button class="text-primary btn">{{ $py->is_active ? 'nonaktifkan' : 'aktifkan' }}</button></form></li>
            @empty
                <li class="text-base-content/65">Belum ada penjamin.</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('patients.payers.add', $patient) }}" class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
            @csrf
            <select name="type" class="border rounded-lg px-2 py-1.5"><option value="bpjs">BPJS</option><option value="asuransi">Asuransi</option><option value="perusahaan">Perusahaan</option></select>
            <input name="provider_name" placeholder="Nama asuransi/perusahaan" class="border rounded-lg px-2 py-1.5">
            <input name="policy_no" placeholder="No. peserta/polis" class="border rounded-lg px-2 py-1.5" required>
            <button class="border rounded-lg py-1.5 btn">Tambah</button>
        </form>
    </div>

    <div class="bg-base-100 rounded-xl shadow p-4">
        <h2 class="font-semibold mb-2">Riwayat kunjungan</h2>
        <table class="w-full text-sm table">
            @forelse($patient->visits as $v)
                <tr class="border-t"><td class="py-1.5">{{ $v->visit_date->format('d M Y') }}</td><td>{{ config("erp.polis.{$v->poli}.label") }}</td><td>{{ $v->doctor?->name }}</td><td>{{ \App\Models\Visit::STATUS[$v->status] }}</td></tr>
            @empty
                <tr><td class="text-base-content/65">Belum ada kunjungan.</td></tr>
            @endforelse
        </table>
    </div>
</div>
@php $finished = $patient->visits->filter(fn ($v) => \App\Core\Emr\MedicalHistory::locked($v))->sortByDesc('visit_date'); @endphp
<div class="grid gap-4 lg:grid-cols-2 mt-4 text-sm">
    <form method="POST" target="_blank" class="bg-base-100 rounded-xl shadow p-4 space-y-2" onsubmit="this.action=this.querySelector('[name=visit]').value">@csrf
        <h2 class="font-semibold">Cetak Resume</h2>
        @if($finished->isEmpty())<p class="text-base-content/65">Belum ada kunjungan dengan RME terkunci.</p>@else
        <select name="visit" aria-label="Kunjungan" class="select select-bordered select-sm w-full">@foreach($finished as $fv)<option value="{{ route('emr.records.resume', $fv) }}">{{ \Illuminate\Support\Carbon::parse($fv->visit_date)->format('d/m/Y') }} · {{ $polis[$fv->poli] ?? $fv->poli }} · {{ $fv->doctor?->name }}</option>@endforeach</select>
        <select name="purpose" aria-label="Keperluan" class="select select-bordered select-sm w-full"><option value="">- pilih keperluan -</option>@foreach(\App\Modules\Emr\Http\RecordController::PURPOSES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        <input name="purpose_note" placeholder="Keperluan lainnya" aria-label="Keperluan lainnya" class="input input-bordered input-sm w-full">
        <button class="btn btn-sm btn-outline">Cetak Resume</button>@endif
    </form>
    <form method="POST" action="{{ route('emr.records.upload', $patient) }}" enctype="multipart/form-data" class="bg-base-100 rounded-xl shadow p-4 space-y-2">@csrf
        <h2 class="font-semibold">Unggah Dokumen</h2>
        <select name="category" aria-label="Kategori" class="select select-bordered select-sm w-full">@foreach(\App\Models\PatientDocument::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        <input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="file-input file-input-bordered file-input-sm w-full"><button class="btn btn-sm btn-outline">Unggah Dokumen</button>
    </form>
</div>
@endsection
