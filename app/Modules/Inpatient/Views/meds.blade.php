@extends('layouts.app')
@section('title', 'Jadwal Obat')
@section('content')
@include('inpatient::_nav', ['title' => 'Jadwal Obat'])
<form method="GET" class="mb-3 flex items-end gap-2"><label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Tanggal</span><input type="date" name="date" value="{{ $date->toDateString() }}" class="input input-bordered input-sm"></label><button class="btn btn-sm btn-outline">Tampilkan</button></form>
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Jam</th><th>Kamar</th><th>Pasien</th><th>Obat</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($slots as $s)
        <tr @class(['bg-error/5' => $s['late']])><td class="font-mono">{{ $s['at']->format('H.i') }}</td><td>{{ $s['admission']->room_code }}</td><td>{{ $s['admission']->patient->name }}</td>
            <td>{{ $s['order']->drug_name }} {{ $s['order']->dose }} · {{ $s['order']->route }}</td>
            <td>@if($s['given'])Diberikan {{ $s['given']->given_at->format('H.i') }} ({{ (float) $s['given']->qty }})@elseif($s['late'])<span class="font-semibold text-error">Terlambat</span>@else Belum @endif</td>
            <td>@if(! $s['given'] && in_array(auth()->user()->role, [...\App\Core\Inpatient\InpatientService::NURSES, 'outlet_admin', 'admin', 'owner'], true))
                <form method="POST" action="{{ route('inpatient.med.give', $s['admission']) }}" class="flex gap-1">@csrf<input type="hidden" name="item_id" value="{{ $s['order']->item_id }}"><input type="hidden" name="scheduled_at" value="{{ $s['at']->format('Y-m-d H:i') }}">
                    <input name="qty" value="1" inputmode="decimal" aria-label="Jumlah" class="input input-bordered input-xs w-14"><button class="btn btn-xs btn-primary">Catat Pemberian</button></form>@endif</td></tr>
    @empty<tr><td colspan="6" class="text-base-content/65">Tidak ada jadwal obat.</td></tr>@endforelse</tbody>
</table></div>
@endsection
