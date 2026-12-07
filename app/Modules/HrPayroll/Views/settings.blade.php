@extends('layouts.app')
@section('title', 'Pengaturan SDM')
@section('content')
@php $st = ['pending' => 'Menunggu Finance', 'approved' => 'Disetujui', 'rejected' => 'Ditolak']; @endphp
<x-page-header title="Pengaturan SDM" subtitle="Tarif BPJS dan jatah cuti berlaku per periode. HR mengusulkan, Finance menyetujui; aturan lama tetap disimpan." />
@if(! request()->routeIs('payroll.rules'))@include('hrpayroll::_tabs')@endif
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-3">
    @foreach($labels as $k => $l)<div class="rounded-xl bg-base-100 p-4 shadow"><div class="text-xs text-base-content/65">{{ $l }} · berlaku {{ now()->format('Y-m') }}</div><div class="text-2xl font-semibold">{{ rtrim(rtrim(number_format($current[$k], 2, ',', '.'), '0'), ',') }}</div></div>@endforeach
</div>
<div class="mb-4 rounded-xl bg-base-100 p-4 text-sm shadow">PPh 21: {{ $hasPph ? 'aktif, memakai TER bulanan (PMK 168/2023); Desember dihitung setahun.' : 'belum aktif.' }}
    @can('hr.rules.manage')@if(! $hasPph)<form method="POST" action="{{ route('payroll.defaults') }}" class="inline">@csrf<button class="btn btn-outline btn-xs ml-2">Aktifkan PPh 21</button></form>@endif
    <a class="link ml-2" href="{{ route('entity.index', 'payroll_components') }}">Komponen gaji lain</a>@endcan</div>

@can('hr.rules.manage')
<form method="POST" action="{{ route('payroll.rules.propose') }}" class="mb-4 flex flex-wrap items-end gap-2 rounded-xl bg-base-100 p-4 text-sm shadow">@csrf
    <select name="key" class="select select-bordered select-sm">@foreach($labels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
    <input name="value" type="number" step="0.01" min="0" placeholder="Nilai" required class="input input-bordered input-sm w-28">
    <input name="effective_from" placeholder="Berlaku mulai YYYY-MM" value="{{ now()->addMonth()->format('Y-m') }}" required class="input input-bordered input-sm w-44">
    <button class="btn btn-primary btn-sm">Ajukan ke Finance</button></form>
@endcan

<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>Aturan</th><th>Nilai</th><th>Berlaku mulai</th><th>Status</th><th>Diusulkan</th><th></th></tr></thead>
@forelse($rules as $r)<tr><td>{{ $labels[$r->key] ?? $r->key }}</td><td>{{ rtrim(rtrim(number_format($r->value, 2, ',', '.'), '0'), ',') }}</td><td>{{ $r->effective_from }}</td><td>{{ $st[$r->status] ?? $r->status }}@if($r->reject_reason)<div class="text-xs text-error">{{ $r->reject_reason }}</div>@endif</td><td>{{ $users[$r->created_by] ?? '' }}</td>
    <td>@if($r->status === 'pending')@can('hr.rules.approve')<form method="POST" action="{{ route('payroll.rules.decide', $r->id) }}" class="flex gap-1">@csrf<button name="decision" value="approved" class="btn btn-primary btn-xs">Setujui</button><input name="reason" placeholder="Alasan" class="input input-bordered input-xs w-28"><button name="decision" value="rejected" class="btn btn-outline btn-xs">Tolak</button></form>@endcan @endif</td></tr>
@empty<tr><td colspan="6" class="text-base-content/65">Belum ada perubahan aturan.</td></tr>@endforelse</table></div>
@endsection
