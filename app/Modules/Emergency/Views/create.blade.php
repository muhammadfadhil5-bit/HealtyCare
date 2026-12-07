@extends('layouts.app')
@section('title', 'Pendaftaran IGD')
@section('content')
@include('emergency::_nav', ['title' => 'Pendaftaran IGD'])
@php $known = old('identity_known', request('known', '1')); $pid = old('patient_id', request('patient_id')); @endphp
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<form method="GET" class="mb-4 flex flex-wrap items-end gap-2 rounded-xl bg-base-100 p-4 shadow">
    <input type="hidden" name="known" value="1">
    <label class="form-control flex flex-col gap-1"><span class="label-text">Cari pasien (No. RM / NIK / nama)</span><input name="q" value="{{ $q }}" class="input input-bordered input-sm w-72"></label>
    <button class="btn btn-outline">Cari</button>
    @if($q)<div class="w-full text-sm">@forelse($found as $p)
        <a class="link mr-3" href="{{ route('igd.create', ['known' => 1, 'patient_id' => $p->id, 'q' => $q]) }}">{{ $p->name }} · {{ $p->mrn }} · {{ $p->birth_date->format('d/m/Y') }}</a>
    @empty<span class="text-base-content/65">Pasien tidak ditemukan. Isi data pasien baru di bawah.</span>@endforelse</div>@endif
</form>

<form method="POST" action="{{ route('igd.store') }}" class="space-y-4" id="er-register">@csrf
    @php $picked = $pid ? \App\Models\Patient::find($pid) : null; @endphp
    <section class="rounded-xl bg-base-100 p-4 shadow">
        <h2 class="mb-3 font-semibold">Identitas pasien</h2>
        <fieldset class="mb-4"><legend class="mb-1 text-sm font-medium">Identitas diketahui?</legend>
            <div class="join">
                <label class="join-item btn btn-sm has-[:checked]:btn-primary"><input type="radio" name="identity_known" value="1" class="sr-only" @checked($known === '1')> Ya</label>
                <label class="join-item btn btn-sm has-[:checked]:btn-primary"><input type="radio" name="identity_known" value="0" class="sr-only" @checked($known === '0')> Tidak (pasien sementara)</label>
            </div>
        </fieldset>
        <div class="grid gap-3 md:grid-cols-3">
            <div data-known="1" class="contents">
                @if($picked)
                    <input type="hidden" name="patient_id" value="{{ $picked->id }}">
                    <div class="md:col-span-3 flex items-center justify-between rounded-lg bg-base-200 p-3 text-sm"><span>Pasien: <strong>{{ $picked->name }}</strong> · {{ $picked->mrn }} · {{ $picked->sex }} · {{ $picked->age }} th</span><a class="link" href="{{ route('igd.create') }}">Ganti</a></div>
                @else
                    <label class="form-control flex flex-col gap-1 md:col-span-2"><span class="label-text text-sm">Nama</span><input name="name" value="{{ old('name') }}" class="input input-bordered input-sm w-full"></label>
                    <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Tanggal lahir</span><input type="date" name="birth_date" value="{{ old('birth_date') }}" class="input input-bordered input-sm w-full"></label>
                @endif
            </div>
            <div data-known="0" class="contents">
                <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Perkiraan umur (tahun)</span><input type="number" min="0" name="estimated_age" value="{{ old('estimated_age') }}" class="input input-bordered input-sm w-full"></label>
                <p class="self-end text-xs text-base-content/65 md:col-span-2">Nama otomatis "Tanpa Nama [L/P] [jam datang]" dan No. RM sementara berawalan T-.</p>
            </div>
            @unless($picked)
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Jenis kelamin</span><select name="sex" class="select select-bordered select-sm w-full"><option value="">Pilih…</option><option value="L" @selected(old('sex') === 'L')>Laki-laki</option><option value="P" @selected(old('sex') === 'P')>Perempuan</option></select></label>
            @endunless
        </div>
    </section>
    <section class="rounded-xl bg-base-100 p-4 shadow">
        <h2 class="mb-3 font-semibold">Kedatangan</h2>
        <div class="grid gap-3 md:grid-cols-2">
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Cara datang</span><select name="arrival_mode" class="select select-bordered select-sm w-full"><option value="">Pilih…</option>@foreach(\App\Models\ErCase::ARRIVAL as $k => $l)<option value="{{ $k }}" @selected(old('arrival_mode') === $k)>{{ $l }}</option>@endforeach</select></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Penjamin</span><select name="payer_type" class="select select-bordered select-sm w-full">@foreach($payers as $k => $l)<option value="{{ $k }}" @selected(old('payer_type', 'umum') === $k)>{{ $l }}{{ $k === 'umum' ? ' (sementara)' : '' }}</option>@endforeach</select></label>
            <label class="form-control flex flex-col gap-1 md:col-span-2"><span class="label-text text-sm">Keluhan utama</span><textarea name="complaint" rows="2" class="textarea textarea-bordered w-full">{{ old('complaint') }}</textarea></label>
        </div>
    </section>
    <section class="rounded-xl bg-base-100 p-4 shadow">
        <h2 class="mb-3 font-semibold">Pengantar <span class="text-sm font-normal text-base-content/65">(opsional)</span></h2>
        <div class="grid gap-3 md:grid-cols-2">
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Nama</span><input name="escort_name" value="{{ old('escort_name') }}" class="input input-bordered input-sm w-full"></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Nomor HP</span><input name="escort_phone" value="{{ old('escort_phone') }}" inputmode="tel" class="input input-bordered input-sm w-full"></label>
        </div>
    </section>
    <div class="flex justify-end"><button class="btn btn-error">Daftarkan ke IGD</button></div>
</form>
<script>
    (() => {
        const f = document.getElementById('er-register');
        const sync = () => { const v = f.querySelector('[name=identity_known]:checked')?.value; f.querySelectorAll('[data-known]').forEach(b => { b.style.display = b.dataset.known !== v ? 'none' : ''; b.querySelectorAll('input,select').forEach(i => i.disabled = b.dataset.known !== v); }); };
        f.querySelectorAll('[name=identity_known]').forEach(r => r.addEventListener('change', sync)); sync();
    })();
</script>
@endsection
