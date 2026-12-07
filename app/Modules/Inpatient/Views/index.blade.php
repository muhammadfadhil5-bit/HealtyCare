@extends('layouts.app')
@section('title', 'Pasien Rawat Inap')
@section('content')
@include('inpatient::_nav', ['title' => 'Pasien Rawat Inap'])
@php $classes = \App\Core\Inpatient\InpatientService::classes(); @endphp
<div class="overflow-x-auto rounded-xl bg-base-100 shadow"><table class="table text-sm">
    <thead class="bg-base-200 text-base-content/65"><tr><th>Kamar</th><th>Pasien</th><th>Dokter penanggung jawab</th><th>Masuk</th><th>Lama dirawat</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($list as $a)
        <tr><td class="font-mono font-semibold">{{ $a->room_code }}<div class="font-sans text-xs font-normal text-base-content/65">{{ $classes[$a->room_class] ?? $a->room_class }}</div></td>
            <td>{{ $a->patient->name }}<div class="text-xs text-base-content/65">{{ $a->patient->mrn }} · {{ \App\Models\RoomRequest::SOURCE[$a->source] ?? '' }}</div>
                @if(\App\Core\Inpatient\InpatientService::depositOverdue($a))<div class="text-xs font-semibold text-error">Deposit lewat 24 jam</div>@endif</td>
            <td>{{ $a->doctor?->name ?? '—' }}</td><td>{{ $a->checked_in_at->format('d/m H.i') }}</td>
            <td>{{ intdiv((int) $a->checked_in_at->diffInMinutes($a->discharge_at ?? now()), 1440) }} hari {{ intdiv((int) $a->checked_in_at->diffInMinutes($a->discharge_at ?? now()) % 1440, 60) }} jam</td>
            <td>{{ \App\Models\Admission::STATUS[$a->status] }}</td><td><a class="btn btn-sm btn-ghost btn-square" href="{{ route('inpatient.show', $a) }}" title="Buka rawat inap" aria-label="Buka rawat inap"><x-menu-icon name="eye" /><span class="sr-only">Buka rawat inap</span></a></td></tr>
    @empty<tr><td colspan="7" class="text-base-content/65">Belum ada pasien dirawat.</td></tr>@endforelse</tbody>
</table></div>
@endsection
