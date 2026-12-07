@extends('layouts.app')
@section('title', 'Reservasi Rawat Inap')
@section('content')
@include('inpatient::_nav', ['title' => 'Reservasi Rawat Inap'])
@php $cls = \App\Core\Inpatient\InpatientService::classes(); @endphp
@if(in_array(auth()->user()->role, ['registration', 'outlet_admin', 'admin', 'owner'], true))
<div class="mb-4 rounded-xl bg-base-100 p-4 shadow">
    <form method="GET" class="flex flex-wrap items-end gap-2"><label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Cari pasien (No. RM / NIK / nama)</span><input name="q" value="{{ $q }}" class="input input-bordered input-sm w-72"></label><button class="btn btn-sm btn-outline">Cari</button></form>
    @if($q)<div class="mt-2 text-sm">@forelse($found as $p)<a class="link mr-3" href="{{ route('inpatient.reservations', ['patient_id' => $p->id]) }}">{{ $p->name }} · {{ $p->mrn }}</a>@empty<span class="text-base-content/65">Pasien tidak ditemukan; daftarkan dulu di Pendaftaran.</span>@endforelse</div>@endif
    @if($picked)
    <form method="POST" action="{{ route('inpatient.reserve') }}" class="mt-4 grid gap-3 md:grid-cols-3">@csrf
        <input type="hidden" name="patient_id" value="{{ $picked->id }}">
        <div class="md:col-span-3 rounded-lg bg-base-200 p-2 text-sm">Pasien: <strong>{{ $picked->name }}</strong> · {{ $picked->mrn }}</div>
        <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Jalur</span><select name="source" class="select select-bordered select-sm w-full"><option value="reservasi">Reservasi terencana</option><option value="rujukan">Rujukan dari luar</option></select></label>
        <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Kelas kamar</span><select name="room_class" class="select select-bordered select-sm w-full"><option value="">Pilih kelas…</option>@foreach($cls as $k => $l)<option value="{{ $k }}" @selected(old('room_class') === $k)>{{ $l }}</option>@endforeach</select></label>
        <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Rencana masuk</span><input type="datetime-local" name="planned_at" value="{{ old('planned_at') }}" class="input input-bordered input-sm w-full"></label>
        <label class="form-control flex flex-col gap-1"><span class="label-text text-sm">Penjamin</span><select name="payer_type" class="select select-bordered select-sm w-full">@foreach(config('erp.payers') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
        <label class="form-control flex flex-col gap-1 md:col-span-2"><span class="label-text text-sm">Alasan rawat / diagnosa awal</span><input name="reason" value="{{ old('reason') }}" class="input input-bordered input-sm w-full"></label>
        <div class="md:col-span-3 flex justify-end"><button class="btn btn-sm btn-primary">Simpan Reservasi</button></div>
    </form>
    @endif
</div>
@endif
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Rencana masuk</th><th>Pasien</th><th>Jalur</th><th>Kelas</th><th>Status</th></tr></thead>
    <tbody>@forelse($list as $r)<tr><td>{{ $r->planned_at?->format('d/m H.i') ?? '—' }}</td><td>{{ $r->patient->name }}</td><td>{{ \App\Models\RoomRequest::SOURCE[$r->source] }}</td><td>{{ $cls[$r->room_class] ?? $r->room_class }}</td><td>{{ \App\Models\RoomRequest::STATUS[$r->status] }}</td></tr>
    @empty<tr><td colspan="5" class="text-base-content/65">Belum ada reservasi.</td></tr>@endforelse</tbody>
</table></div>
@endsection
