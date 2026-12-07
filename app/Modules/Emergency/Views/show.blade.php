@extends('layouts.app')
@section('title', 'IGD '.$case->ticket)
@section('content')
@include('emergency::_nav', ['title' => 'Kasus IGD '.$case->ticket])
@php $role = auth()->user()->role; $active = in_array($case->status, \App\Models\ErCase::ACTIVE, true); $t = $case->triage ?? []; @endphp
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><ul class="list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

<div class="mb-4 rounded-xl bg-base-100 p-4 shadow">
    <div class="flex flex-wrap items-center gap-2">
        <span class="font-mono text-lg font-semibold">{{ $case->ticket }}</span>
        @include('emergency::_category', ['cat' => $case->category])
        <span class="text-lg font-semibold">{{ $case->patient->name }}</span>
        @if($case->patient->is_temporary)<span class="badge badge-outline">Pasien sementara</span>@endif
        @if($case->over24h())<span class="font-semibold text-error">Lewat 24 jam</span>@endif
    </div>
    <div class="mt-1 text-sm text-base-content/70">No. RM {{ $case->patient->mrn }} · {{ $case->patient->sex }} · {{ $case->patient->age }} th · Datang {{ $case->arrived_at->format('d/m H.i') }} ({{ \App\Models\ErCase::ARRIVAL[$case->arrival_mode] }}) · Lama di IGD {{ $case->durationLabel() }}
        @if($case->escort_name) · Pengantar {{ $case->escort_name }} {{ $case->escort_phone }}@endif</div>
    <div class="mt-1 text-sm">Status: <strong>{{ \App\Models\ErCase::STATUS[$case->status] }}</strong> · Dokter: {{ $case->doctor?->name ?? '—' }} · Penjamin: {{ config("erp.payers.{$case->visit->payer_type}") }}@if($case->visit->payer_requested) <span class="text-warning">(sementara) – {{ config("erp.payers.{$case->visit->payer_requested}") }} {{ \App\Models\Visit::PAYER_STATUS[$case->visit->payer_status] ?? '' }}</span>@endif</div>
    <div class="mt-3 flex flex-wrap gap-2">
        @if($role === 'doctor' && $active)<form method="POST" action="{{ route('igd.handle', $case) }}">@csrf<button class="btn btn-sm btn-primary">{{ in_array($case->status, ['handled', 'observation'], true) ? 'Lanjutkan Pemeriksaan' : 'Tangani' }}</button></form>@endif
        @if($case->status === 'handled' && in_array($role, ['nurse', 'doctor'], true))<form method="POST" action="{{ route('igd.observe.start', $case) }}">@csrf<button class="btn btn-sm btn-outline">Mulai Observasi</button></form>@endif
        @if($case->visit->consultation && $role !== 'doctor' && auth()->user()->can('emr.view'))<a class="btn btn-sm btn-ghost btn-square" href="{{ route('emr.show', $case->visit_id) }}" title="Lihat Pemeriksaan" aria-label="Lihat Pemeriksaan"><x-menu-icon name="eye" /><span class="sr-only">Lihat Pemeriksaan</span></a>@endif
        @if($case->patient->is_temporary && in_array($role, ['registration', 'outlet_admin', 'admin', 'owner'], true))<a class="btn btn-sm btn-outline" href="{{ route('igd.merge.form', $case->patient) }}">Gabungkan / Lengkapi Pasien</a>@endif
    </div>
</div>

<div class="grid items-start gap-4 xl:grid-cols-2">
    <section class="rounded-xl bg-base-100 p-4 shadow">
        <h2 class="mb-2 font-semibold">Triase IGD @if(! $case->triaged_at)<span class="text-sm font-medium text-warning">· Belum lengkap</span>@endif</h2>
        @if($case->triaged_at)
            <div class="text-sm">Waktu triase {{ $case->triaged_at->format('d/m H.i') }}</div>
            <div class="mt-1 flex flex-wrap gap-x-4 text-sm">@foreach(\App\Models\ErCase::VITALS as $k => $l)@if(filled($t['vitals'][$k] ?? null))<span><span class="text-base-content/65">{{ $l }}</span> <strong>{{ $t['vitals'][$k] }}</strong></span>@endif @endforeach</div>
            @if(! empty($t['vitals_reason']))<div class="text-sm">Tanda vital tidak diukur: {{ $t['vitals_reason'] }}</div>@endif
            <div class="text-sm">Keluhan utama: {{ $case->visit->complaint }}</div>
            @if(! empty($t['anamnesis']))<div class="text-sm">Anamnesis: {{ $t['anamnesis'] }}</div>@endif
        @endif
        @if($active && $role === 'nurse' && ! $case->triaged_at)
            <form method="POST" action="{{ route('igd.triage', $case) }}" class="mt-2 space-y-4">@csrf
                @include('emergency::_category_pick')
                @include('emergency::_vitals', ['values' => []])
                <label class="form-control flex flex-col gap-1"><span class="label-text text-sm font-medium">Keluhan utama</span><input name="complaint" value="{{ old('complaint', $case->visit->complaint) }}" class="input input-bordered input-sm w-full"></label>
                <label class="form-control flex flex-col gap-1"><span class="label-text text-sm font-medium">Anamnesis singkat</span><textarea name="anamnesis" rows="2" class="textarea textarea-bordered w-full">{{ old('anamnesis') }}</textarea></label>
                <div class="flex justify-end"><button class="btn btn-primary">Simpan Triase</button></div>
            </form>
        @endif
        @if($active && $role === 'nurse' && $case->triaged_at)
            <form method="POST" action="{{ route('igd.category', $case) }}" class="mt-4 space-y-3 border-t border-base-200 pt-4">@csrf
                <h3 class="text-sm font-semibold">Ubah Kategori</h3>
                @include('emergency::_category_pick', ['selected' => $case->category])
                <label class="form-control flex flex-col gap-1"><span class="label-text text-xs text-base-content/70">Alasan perubahan</span><input name="reason" class="input input-bordered input-sm w-full" placeholder="mis. sesak memburuk"></label>
                <div class="flex justify-end"><button class="btn btn-sm btn-outline">Ubah Kategori</button></div>
            </form>
        @endif
        @if($case->category_history)
            <h3 class="mt-3 text-sm font-semibold">Riwayat kategori</h3>
            <ul class="text-sm" data-category-history>@foreach($case->category_history as $h)<li>{{ \Illuminate\Support\Carbon::parse($h['at'])->format('d/m H.i') }} · {{ \App\Models\ErCase::CATEGORY[$h['from']] ?? 'Belum triase' }} → {{ \App\Models\ErCase::CATEGORY[$h['to']] }} · {{ $h['reason'] }} ({{ $h['by'] }})</li>@endforeach</ul>
        @endif
    </section>

    <section class="rounded-xl bg-base-100 p-4 shadow">
        <h2 class="mb-2 font-semibold">Catatan Observasi @if($case->observation_started_at)<span class="text-sm font-normal text-base-content/65">sejak {{ $case->observation_started_at->format('d/m H.i') }}</span>@endif</h2>
        @if(in_array($case->status, ['handled', 'observation'], true) && in_array($role, ['nurse', 'doctor'], true))
            <form method="POST" action="{{ route('igd.observe', $case) }}" class="mb-4 space-y-3 border-b border-base-200 pb-4">@csrf
                @include('emergency::_vitals', ['values' => []])
                <label class="form-control flex flex-col gap-1"><span class="label-text text-sm font-medium">Catatan</span><textarea name="note" rows="2" class="textarea textarea-bordered w-full">{{ old('note') }}</textarea></label>
                <div class="flex justify-end"><button class="btn btn-sm btn-outline">Simpan Catatan</button></div>
            </form>
        @endif
        <ul class="space-y-2 text-sm">@forelse($case->observations as $o)
            <li class="border-b border-base-200 pb-1"><span class="text-base-content/65">{{ $o->recorded_at->format('d/m H.i') }} · {{ $o->recorder?->name }}</span>
                <div>@foreach(\App\Models\ErCase::VITALS as $k => $l)@if(filled($o->vitals[$k] ?? null)){{ $l }} {{ $o->vitals[$k] }} · @endif @endforeach{{ $o->vitals['reason'] ?? '' }}</div>@if($o->note)<div>{{ $o->note }}</div>@endif</li>
        @empty<li class="text-base-content/65">Belum ada catatan.</li>@endforelse</ul>
    </section>
</div>

@if($case->disposition)
<section class="mt-4 rounded-xl bg-base-100 p-4 shadow">
    <h2 class="mb-2 font-semibold">Disposisi: {{ \App\Models\ErCase::DISPOSITION[$case->disposition] }} <span class="text-sm font-normal text-base-content/65">{{ $case->disposed_at->format('d/m H.i') }}</span></h2>
    <dl class="grid gap-x-4 text-sm sm:grid-cols-[12rem_1fr]">@foreach(['condition' => 'Kondisi saat pulang', 'reason' => 'Alasan', 'room_class' => 'Kelas kamar diminta', 'hospital' => 'RS tujuan', 'time_of_death' => 'Waktu meninggal', 'cause' => 'Sebab', 'responsible' => 'Penanggung jawab'] as $k => $l)@if(filled($case->disposition_data[$k] ?? null))<dt class="text-base-content/65">{{ $l }}</dt><dd>{{ $k === 'room_class' ? (['vip' => 'VIP', 'kelas1' => 'Kelas 1', 'kelas2' => 'Kelas 2', 'kelas3' => 'Kelas 3'][$case->disposition_data[$k]] ?? $case->disposition_data[$k]) : $case->disposition_data[$k] }}</dd>@endif @endforeach</dl>
    <div class="mt-3 flex flex-wrap gap-2">
        @if($case->disposition === 'dirujuk')<a target="_blank" class="btn btn-sm btn-outline" href="{{ route('igd.print', [$case, 'rujukan']) }}">Cetak surat rujukan</a>@endif
        @if($case->disposition === 'meninggal')<a target="_blank" class="btn btn-sm btn-outline" href="{{ route('igd.print', [$case, 'kematian']) }}">Cetak surat keterangan kematian</a>@endif
        @if($case->disposition === 'aps')<a target="_blank" class="btn btn-sm btn-outline" href="{{ route('igd.print', [$case, 'aps']) }}">Cetak form APS</a>@endif
        @if($invoice && auth()->user()->can('billing.view'))<a class="btn btn-sm btn-primary btn-square" href="{{ route('billing.show', $invoice) }}" title="Buka tagihan" aria-label="Buka tagihan"><x-menu-icon name="eye" /><span class="sr-only">Buka tagihan</span></a>@endif
        @if($invoice)<span class="self-center text-sm">Tagihan {{ $invoice->number }}: <strong>{{ $invoice->status_label }}</strong></span>@endif
    </div>
    @if($roomRequest)
        <div class="mt-3 rounded-lg bg-base-200 p-3 text-sm" data-room-request>Permintaan kamar: <strong>{{ \App\Models\RoomRequest::STATUS[$roomRequest->status] }}</strong>
            · kelas {{ \App\Core\Inpatient\InpatientService::classes()[$roomRequest->room_class] ?? $roomRequest->room_class }}
            @if($roomRequest->status === 'rejected')<div class="mt-1 text-error">Ditolak: {{ $roomRequest->reject_reason }}</div>@endif
            @if(in_array($roomRequest->status, ['waiting', 'accepted'], true))<div class="mt-1 text-base-content/70">Pasien menunggu di IGD sampai diterima di rawat inap.</div>@endif
        </div>
    @endif
    @php $canRedispose = $role === 'doctor' && (($case->status === 'ranap' && (! $roomRequest || $roomRequest->status === 'rejected')) || ($case->status === 'observation' && $case->visit->consultation?->status === 'final')); @endphp
</section>
@endif
@if($canRedispose ?? ($role === 'doctor' && $case->status === 'observation' && $case->visit->consultation?->status === 'final'))
<section class="mt-4 rounded-xl bg-base-100 p-4 shadow" data-redispose>
    <h2 class="mb-2 font-semibold">Ubah Disposisi</h2>
    <form method="POST" action="{{ route('igd.redispose', $case) }}" class="grid gap-3 md:grid-cols-3">@csrf
        <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Disposisi</span><select name="disposition" class="select select-bordered select-sm w-full">
            @if($case->status === 'ranap')<option value="dirujuk">Rujuk ke RS</option><option value="observation">Kembali Observasi</option>
            @else @foreach(\App\Models\ErCase::DISPOSITION as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach @endif</select></label>
        <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">RS tujuan / kondisi / kelas kamar</span><input name="dispo[hospital]" class="input input-bordered input-sm w-full" placeholder="RS tujuan (bila dirujuk)"></label>
        <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Alasan</span><input name="dispo[reason]" class="input input-bordered input-sm w-full"></label>
        @if($case->status === 'observation')
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Kondisi saat pulang</span><input name="dispo[condition]" class="input input-bordered input-sm w-full"></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Kelas kamar (rawat inap)</span><select name="dispo[room_class]" class="select select-bordered select-sm w-full"><option value="">—</option>@foreach(\App\Core\Inpatient\InpatientService::classes() as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Penanggung jawab (APS)</span><input name="dispo[responsible]" class="input input-bordered input-sm w-full"></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Waktu meninggal</span><input type="datetime-local" name="dispo[time_of_death]" class="input input-bordered input-sm w-full"></label>
            <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Sebab meninggal</span><input name="dispo[cause]" class="input input-bordered input-sm w-full"></label>
            <label class="flex items-center gap-2 self-end text-sm"><input type="checkbox" name="dispo[signed]" value="1" class="checkbox checkbox-sm"> Pernyataan APS ditandatangani</label>
        @endif
        <div class="md:col-span-3 flex justify-end"><button class="btn btn-sm btn-primary">Simpan Disposisi</button></div>
    </form>
</section>
@endif
@endsection
