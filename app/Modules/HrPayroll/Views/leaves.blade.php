@extends('layouts.app')
@section('title', 'Persetujuan Cuti')
@section('content')
<x-page-header title="SDM & Penggajian" subtitle="Persetujuan cuti & izin" />
@include('hrpayroll::_tabs')
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@forelse($pending as $l)
<form method="POST" action="{{ route('payroll.leaves.decide', $l->id) }}" class="bg-base-100 rounded-xl shadow p-4 mb-3 text-sm flex flex-wrap items-center gap-3">@csrf
    <div class="flex-1"><b>{{ $names[$l->employee_id] ?? '' }}</b> · {{ $l->type }} · {{ $l->start_date }} s/d {{ $l->end_date }} ({{ $days($l) }} hari)@if($l->type === 'cuti') · terpakai tahun ini {{ $used($l->employee_id) }}/{{ $quota }}@endif<div class="text-base-content/65">{{ $l->notes }}</div></div>
    <input name="notes" placeholder="Catatan" class="border rounded-lg px-2 py-1.5">
    <button name="decision" value="disetujui" class="bg-primary text-base-100 rounded-lg px-3 py-1.5 btn">Setujui</button><button name="decision" value="ditolak" class="border rounded-lg px-3 py-1.5 btn">Tolak</button></form>
@empty<div class="text-base-content/65">Tidak ada pengajuan.</div>@endforelse
@endsection
