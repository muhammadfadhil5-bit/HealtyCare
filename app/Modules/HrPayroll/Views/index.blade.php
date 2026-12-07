@extends('layouts.app')
@section('title', 'SDM & Penggajian')
@section('content')
<x-page-header title="SDM & Penggajian" subtitle="Karyawan, jadwal, cuti, dan slip gaji."><form method="POST" action="{{ route('payroll.defaults') }}">@csrf<button class="btn btn-outline btn-sm">Isi komponen BPJS & PPh 21</button></form></x-page-header>
@include('hrpayroll::_tabs')
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('payroll.run') }}" class="bg-base-100 rounded-xl shadow p-4 mb-4 flex gap-2 max-w-md text-sm">@csrf<input name="period" value="{{ now()->format('Y-m') }}" class="border rounded-lg px-3 py-2 flex-1"><button class="bg-primary text-base-100 rounded-lg px-4 btn">Hitung gaji periode</button></form>
<div class="bg-base-100 rounded-xl shadow overflow-x-auto"><table class="w-full text-sm table"><thead class="bg-base-200 text-left text-base-content/65"><tr><th class="p-3">Periode</th><th>Karyawan</th><th class="text-right">Bruto</th><th class="text-right">Potongan</th><th class="text-right">Netto</th><th></th></tr></thead>
    @forelse($slips as $s)<tr class="border-t"><td class="p-3">{{ $s->period }}</td><td>{{ $names[$s->employee_id] ?? '' }}</td><td class="text-right">{{ number_format($s->gross, 0, ',', '.') }}</td><td class="text-right">{{ number_format($s->deductions, 0, ',', '.') }}</td><td class="text-right font-semibold">{{ number_format($s->net, 0, ',', '.') }}</td><td><a class="text-primary" href="{{ route('payroll.slip', $s->id) }}">Cetak</a></td></tr>@empty<tr><td class="p-4 text-base-content/65" colspan="6">Belum ada slip.</td></tr>@endforelse</table></div>
@endsection
