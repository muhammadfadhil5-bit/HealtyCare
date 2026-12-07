@extends('layouts.app')
@section('title', 'Kontrak & Pegawai Keluar')
@section('content')
@php $soon = today()->addDays(30)->toDateString(); @endphp
<x-page-header title="Kontrak & Pegawai Keluar" subtitle="Kontrak yang akan habis, dan penandaan pegawai keluar (akun otomatis nonaktif, data tetap disimpan)." />
@include('hrpayroll::_tabs')
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="mb-6 overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm"><thead><tr><th>Pegawai</th><th>Jenis</th><th>Mulai</th><th>Selesai</th></tr></thead>
@forelse($rows as $r)<tr class="{{ $r->contract_end < today()->toDateString() ? 'text-error' : ($r->contract_end <= $soon ? 'text-warning' : '') }}"><td><a class="link" href="{{ route('entity.edit', ['entity' => 'employees', 'id' => $r->id]) }}">{{ $r->name }}</a></td><td>{{ $r->contract_type }}</td><td>{{ $r->contract_start }}</td><td>{{ $r->contract_end }}</td></tr>
@empty<tr><td colspan="4" class="text-base-content/65">Belum ada kontrak dengan tanggal selesai.</td></tr>@endforelse</table></div>
@can('hr.employees.manage')
<h2 class="mb-2 font-semibold">Tandai pegawai keluar</h2>
<form method="POST" action="{{ route('payroll.exit') }}" class="mb-4 flex flex-wrap items-end gap-2 rounded-xl bg-base-100 p-4 text-sm shadow">@csrf
    <select name="employee_id" required class="select select-bordered select-sm"><option value="">Pilih pegawai…</option>@foreach($active as $e)<option value="{{ $e->id }}">{{ $e->name }} ({{ $e->nip }})</option>@endforeach</select>
    <input type="date" name="exit_date" value="{{ today()->toDateString() }}" required class="input input-bordered input-sm"><input name="exit_reason" placeholder="Alasan" required class="input input-bordered input-sm">
    <button class="btn btn-primary btn-sm">Tandai keluar</button></form>
@endcan
@if($exits->isNotEmpty())<div class="text-sm">@foreach($exits as $e)<div>{{ $e->name }} · keluar {{ $e->exit_date }} · {{ $e->exit_reason }}</div>@endforeach</div>@endif
@endsection
