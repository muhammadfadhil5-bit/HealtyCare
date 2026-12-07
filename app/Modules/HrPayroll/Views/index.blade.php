@extends('layouts.app')
@section('title', 'Payroll')
@section('content')
@php
    $rp = fn ($v) => 'Rp'.number_format((float) $v, 0, ',', '.');
    $statusLabel = ['draf' => 'Draf', 'menunggu' => 'Menunggu persetujuan', 'disetujui' => 'Disetujui', 'dibayar' => 'Dibayar'];
    $states = $slips->pluck('status')->map(fn ($s) => $s ?: 'draf')->unique()->values();
    $u = auth()->user();
@endphp
<x-page-header title="Payroll" subtitle="HR menghitung dan mengajukan; Finance menyetujui, mentransfer, lalu menandai Dibayar." />
@if(! request()->routeIs('payroll.finance'))@include('hrpayroll::_tabs')@endif
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="mb-4 flex flex-wrap items-end gap-3">
    <form method="GET" class="flex items-end gap-2 text-sm"><label class="form-control"><span class="label-text text-xs">Periode</span><input name="periode" value="{{ $period }}" class="input input-bordered input-sm w-32" placeholder="YYYY-MM"></label><button class="btn btn-sm">Tampilkan</button></form>
    @can('hr.payroll.run')
        <form method="POST" action="{{ route('payroll.run') }}">@csrf<input type="hidden" name="period" value="{{ $period }}"><button class="btn btn-primary btn-sm">Hitung gaji {{ $period }}</button></form>
        @if($states->contains('draf'))
            <form method="POST" action="{{ route('payroll.run') }}">@csrf<input type="hidden" name="period" value="{{ $period }}"><input type="hidden" name="recalc" value="1"><button class="btn btn-outline btn-sm">Hitung ulang Draf</button></form>
            <form method="POST" action="{{ route('payroll.submit') }}">@csrf<input type="hidden" name="period" value="{{ $period }}"><button class="btn btn-outline btn-sm">Ajukan ke Finance</button></form>
        @endif
    @endcan
    @can('hr.payroll.approve')
        @if($states->contains('menunggu'))
            <form method="POST" action="{{ route('payroll.decide') }}">@csrf<input type="hidden" name="period" value="{{ $period }}"><button name="decision" value="approve" class="btn btn-primary btn-sm">Setujui gaji {{ $period }}</button></form>
            <form method="POST" action="{{ route('payroll.decide') }}" class="flex gap-1">@csrf<input type="hidden" name="period" value="{{ $period }}"><input name="reason" placeholder="Alasan tolak" class="input input-bordered input-sm"><button name="decision" value="reject" class="btn btn-outline btn-sm">Tolak</button></form>
        @endif
    @endcan
    @can('hr.payroll.pay')
        @if($states->contains('disetujui'))
            <form method="POST" action="{{ route('payroll.pay') }}" class="flex items-end gap-1 text-sm">@csrf<input type="hidden" name="period" value="{{ $period }}">
                <select name="bank_account_id" class="select select-bordered select-sm"><option value="">Rekening bank…</option>@foreach($banks as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                <input type="date" name="paid_at" value="{{ today()->toDateString() }}" class="input input-bordered input-sm"><button class="btn btn-primary btn-sm">Tandai Dibayar</button></form>
        @endif
    @endcan
</div>

<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table table-sm">
    <thead><tr><th>Karyawan</th><th class="text-right">Bruto</th><th class="text-right">Fee</th><th class="text-right">PPh 21</th><th class="text-right">BPJS</th><th class="text-right">Potongan</th><th class="text-right">Netto</th><th>Status</th><th></th></tr></thead>
    @forelse($slips as $s)
        <tr><td>{{ $names[$s->employee_id] ?? '' }}</td><td class="text-right">{{ $rp($s->gross) }}</td><td class="text-right">{{ $rp($s->fee_total) }}</td><td class="text-right">{{ $rp($s->pph21) }}</td><td class="text-right">{{ $rp($s->bpjs) }}</td>
            <td class="text-right">{{ $rp($s->deductions) }}</td><td class="text-right font-semibold">{{ $rp($s->net) }}</td>
            <td><span class="badge badge-sm">{{ $statusLabel[$s->status ?: 'draf'] ?? $s->status }}</span>@if($s->reject_reason)<div class="text-xs text-error">Ditolak: {{ $s->reject_reason }}</div>@endif</td>
            <td><a class="link link-primary" href="{{ route('payroll.slip', $s->id) }}">Slip</a></td></tr>
    @empty<tr><td colspan="9" class="text-base-content/65">Belum ada slip untuk {{ $period }}.</td></tr>@endforelse
</table></div>

@if($periods->isNotEmpty())
<div class="mt-4 text-sm text-base-content/70">Periode lain: @foreach($periods as $p)<a class="link mr-2" href="?periode={{ $p->period }}">{{ $p->period }} ({{ $p->n }})</a>@endforeach</div>
@endif
@endsection
