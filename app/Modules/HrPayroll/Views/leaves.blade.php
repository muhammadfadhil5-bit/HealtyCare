@extends('layouts.app')
@section('title', $mode === 'team' ? 'Persetujuan Tim' : 'Cuti & Lembur')
@section('content')
<x-page-header :title="$mode === 'team' ? 'Persetujuan Tim' : 'Cuti & Lembur'" :subtitle="$mode === 'team' ? 'Cuti dan lembur bawahan yang menunggu persetujuan Anda sebagai atasan.' : 'Pengajuan yang sudah disetujui atasan, menunggu keputusan SDM.'" />
@if($mode === 'hr')@include('hrpayroll::_tabs')@endif
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<h2 class="mb-2 font-semibold">Cuti, sakit, dan izin</h2>
@forelse($pending as $l)
<form method="POST" action="{{ route('payroll.leaves.decide', $l->id) }}" class="mb-3 flex flex-wrap items-center gap-3 rounded-xl bg-base-100 p-4 text-sm shadow">@csrf
    <div class="flex-1"><b>{{ $names[$l->employee_id] ?? '' }}</b> · {{ $l->type }} · {{ $l->start_date }} s/d {{ $l->end_date }} ({{ $days($l) }} hari)@if($l->type === 'cuti') · terpakai tahun ini {{ $used($l->employee_id) }}/{{ $quota }}@endif
        @if($l->status === 'menunggu_hr')<span class="badge badge-sm badge-info ml-1">Disetujui atasan</span>@endif
        <div class="text-base-content/65">{{ $l->notes }}</div></div>
    <input name="notes" placeholder="Catatan" class="input input-bordered input-sm">
    <button name="decision" value="disetujui" class="btn btn-primary btn-sm">Setujui</button><button name="decision" value="ditolak" class="btn btn-outline btn-sm">Tolak</button></form>
@empty<div class="mb-4 text-sm text-base-content/65">Tidak ada pengajuan.</div>@endforelse
@if($waiting->isNotEmpty())<div class="mb-6 text-sm text-base-content/65">{{ $waiting->count() }} pengajuan lain masih menunggu atasan langsung.</div>@endif

<h2 class="mb-2 mt-6 font-semibold">Lembur (dihitung otomatis dari absensi)</h2>
@forelse($overtimes as $o)
<form method="POST" action="{{ route('payroll.overtime.decide', $o->id) }}" class="mb-2 flex flex-wrap items-center gap-3 rounded-xl bg-base-100 p-3 text-sm shadow">@csrf
    <div class="flex-1"><b>{{ $names[$o->employee_id] ?? '' }}</b> · {{ $o->work_date }} · {{ rtrim(rtrim(number_format($o->hours, 2, ',', '.'), '0'), ',') }} jam @if($o->status === 'menunggu_hr')<span class="badge badge-sm badge-info ml-1">Disetujui atasan</span>@endif</div>
    <button name="decision" value="disetujui" class="btn btn-primary btn-sm">Setujui</button><button name="decision" value="ditolak" class="btn btn-outline btn-sm">Tolak</button></form>
@empty<div class="text-sm text-base-content/65">Tidak ada lembur menunggu.</div>@endforelse
@if($overtimesWaiting)<div class="mt-2 text-sm text-base-content/65">{{ $overtimesWaiting }} lembur lain masih menunggu atasan langsung.</div>@endif
@endsection
