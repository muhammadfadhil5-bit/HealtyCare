@extends('layouts.app')
@section('title', 'Jadikan Kunjungan')
@section('content')
<a href="{{ route('bookingdesk.index') }}" class="link link-primary text-sm">← Kembali ke booking masuk</a>
<h1 class="text-2xl font-semibold mt-2 mb-1">Jadikan kunjungan</h1>
<div class="mb-2"><span class="badge badge-success">Hadir</span> <span class="text-sm text-base-content/70">Check-in sudah dilakukan. Simpan untuk memberi nomor antrian dan masuk Antrian Triase.</span></div>
<p class="text-sm text-base-content/75 mb-4">{{ $booking->booking_code }} · {{ $booking->patient_name }} · {{ $booking->birth_date?->format('d M Y') ?: 'Tanggal lahir belum tersedia' }} · {{ $booking->poli ? ($polis[$booking->poli] ?? $booking->poli) : $booking->service }} · {{ $booking->visit_date->format('d M Y') }} {{ $booking->visit_time }} · {{ $booking->doctor_name ?: 'Dokter belum ditentukan' }}</p>
@if($errors->any())<div class="alert alert-error mb-4" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<section class="erp-panel mb-4 p-4">
    <h2 class="erp-section-title mb-3">Cari pasien lama</h2>
    <form id="patient-search" method="GET" action="{{ route('bookingdesk.register.form', $booking) }}" class="erp-search">
        <label class="form-control w-full"><span class="label-text">NIK, No. RM, atau No. BPJS</span><input name="patient_q" value="{{ $patientSearch }}" class="input input-bordered w-full" placeholder="Masukkan NIK, No. RM, atau No. BPJS"></label>
        <button class="btn btn-primary">Cari</button>
    </form>
</section>
<form method="POST" action="{{ route('bookingdesk.register', $booking) }}" class="erp-panel max-w-4xl space-y-4 p-4 md:p-5">@csrf
    <h2 class="erp-section-title">Data dari booking</h2>
    <div class="form-sections">
        <label class="form-control"><span class="label-text">Nama lengkap <span class="text-error">* wajib</span></span><input name="patient_name" value="{{ old('patient_name', $booking->patient_name) }}" class="input input-bordered w-full" required maxlength="150"></label>
        <label class="form-control"><span class="label-text">No. HP</span><input name="phone" value="{{ old('phone', $booking->phone) }}" class="input input-bordered w-full"></label>
        <label class="form-control"><span class="label-text">Jenis identitas <span class="text-error">* wajib</span></span><select name="identity_type" class="select select-bordered w-full" required><option value="NIK" @selected(old('identity_type', $booking->identity_type) === 'NIK')>NIK</option><option value="NIK_WALI" @selected(old('identity_type', $booking->identity_type) === 'NIK_WALI')>NIK wali</option><option value="PASPOR" @selected(old('identity_type', $booking->identity_type) === 'PASPOR')>Paspor</option></select></label>
        <label class="form-control"><span class="label-text">Nomor identitas <span class="text-error">* wajib</span></span><input name="identity_number" value="{{ old('identity_number', $booking->identity_number ?: $booking->nik) }}" class="input input-bordered w-full" required></label>
        <label class="form-control"><span class="label-text">NIK wali</span><input name="guardian_nik" value="{{ old('guardian_nik', $booking->guardian_nik) }}" class="input input-bordered w-full"></label>
        <label class="form-control"><span class="label-text">Tanggal lahir <span class="text-error">* wajib</span></span><input type="date" name="birth_date" value="{{ old('birth_date', $booking->birth_date?->toDateString()) }}" class="input input-bordered w-full" required></label>
        <label class="form-control"><span class="label-text">Jenis kelamin <span class="text-error">* wajib</span></span><select name="sex" class="select select-bordered w-full" required><option value="L" @selected(old('sex', $booking->sex) === 'L')>Laki-laki</option><option value="P" @selected(old('sex', $booking->sex) === 'P')>Perempuan</option></select></label>
        <label class="form-control"><span class="label-text">Alamat</span><textarea name="address" class="textarea textarea-bordered w-full">{{ old('address', $booking->address) }}</textarea></label>
        <label class="form-control"><span class="label-text">Poli <span class="text-error">* wajib</span></span><select name="poli" class="select select-bordered w-full" required>@foreach($polis as $key => $label)<option value="{{ $key }}" @selected(old('poli', $suggestedPoli) === $key)>{{ $label }}</option>@endforeach</select></label>
        <x-payer-check :payers="$payers" />
    </div>
    @if($booking->complaint)<p class="text-sm"><span class="font-medium">Keluhan:</span> {{ $booking->complaint }}</p>@endif
    <div class="divider"></div>
    <h2 class="erp-section-title">Konfirmasi pasien</h2>
    @if($automaticPatient)
        <div class="alert alert-success"><span>Cocok otomatis: {{ $automaticPatient->name }} · {{ $automaticPatient->mrn }}. Data master pasien akan dipakai.</span></div>
        <input type="hidden" name="patient_action" value="existing"><input type="hidden" name="patient_id" value="{{ $automaticPatient->id }}">
    @else
        <p class="text-sm text-base-content/75">Pastikan identitas pasien. Kecocokan selain nama dan tanggal lahir yang tepat perlu dikonfirmasi petugas.</p>
        <label class="flex min-h-11 items-center gap-2"><input type="radio" name="patient_action" value="new" class="radio" @checked(old('patient_action', $patients->isEmpty() ? 'new' : '') === 'new') required><span>Buat pasien baru</span></label>
        @if($patients->isNotEmpty())
            <label class="flex min-h-11 items-center gap-2"><input type="radio" name="patient_action" value="existing" class="radio" @checked(old('patient_action') === 'existing') required><span>Gunakan pasien lama yang ditemukan</span></label>
            <label class="form-control"><span class="label-text">Pilih pasien <span class="text-error">* wajib jika memakai pasien lama</span></span><select name="patient_id" class="select select-bordered w-full"><option value="">Pilih pasien</option>@foreach($patients as $patient)<option value="{{ $patient->id }}" @selected(old('patient_id') === $patient->id)>{{ $patient->name }} · {{ $patient->mrn }} · {{ $patient->birth_date?->format('d M Y') }} · {{ $patient->phone ?: 'Tanpa no. HP' }}</option>@endforeach</select></label>
        @endif
    @endif
    <input type="hidden" name="patient_lookup" value="{{ $patientSearch }}">
    <div class="erp-form-actions">
        <a href="{{ route('bookingdesk.index') }}" class="btn btn-outline">Kembali</a>
        <button class="btn btn-primary">Jadikan Kunjungan</button>
    </div>
</form>
@endsection
