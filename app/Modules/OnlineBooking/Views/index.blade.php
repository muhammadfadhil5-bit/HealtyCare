@extends('layouts.app')
@section('title', 'Booking Online')
@section('content')
<x-page-header title="Booking Online" :subtitle="'Pemesanan dari pasien untuk semua cabang · '.$bookings->total().' booking'" />
<p class="mb-2 text-xs text-base-content/70 sm:hidden">Geser tabel ke samping untuk melihat semua kolom.</p>
<div class="table-wrap rounded-xl bg-base-100 shadow"><table class="table table-zebra min-w-[900px] text-sm">
    <thead><tr><th>Jadwal</th><th>Pasien</th><th>Cabang</th><th>Layanan</th><th>Status</th><th>Ubah status</th></tr></thead>
    <tbody>
    @forelse($bookings as $b)
        <tr>
            <td class="whitespace-nowrap"><div class="font-medium">{{ $b->visit_date->translatedFormat('d M Y') }}</div><div class="text-xs text-base-content/65">{{ $b->visit_time ? substr($b->visit_time, 0, 5) : 'Jam bebas' }}@if($b->booking_code) · {{ $b->booking_code }}@endif</div></td>
            <td><div class="font-medium">{{ $b->patient_name }}</div><div class="text-xs text-base-content/65">{{ $b->phone }}</div></td>
            <td>{{ $b->outlet->name }}</td>
            <td>{{ config("erp.services.{$b->service}.label") ?? config("erp.polis.{$b->service}.label") ?? ucfirst((string) $b->service) }}@if($b->doctor_name)<div class="text-xs text-base-content/65">{{ $b->doctor_name }}</div>@endif</td>
            <td><span class="badge badge-sm badge-soft {{ \App\Models\Booking::BADGES[$b->status] ?? 'badge-ghost' }} whitespace-nowrap">{{ \App\Models\Booking::STATUSES[$b->status] ?? ucfirst($b->status) }}</span></td>
            <td>@if(! $b->visit_id && in_array($b->status, ['dipesan', 'batal'], true))
                    <form method="POST" action="{{ route('bookings.status', $b) }}">@csrf<label class="sr-only" for="bs-{{ $b->id }}">Ubah status booking {{ $b->patient_name }}</label><select id="bs-{{ $b->id }}" name="status" onchange="this.form.submit()" class="select select-bordered select-sm w-36">@foreach($statuses as $k => $l)<option value="{{ $k }}" @selected($b->status === $k)>{{ $l }}</option>@endforeach</select></form>
                @else<span class="text-xs text-base-content/60">{{ $b->visit_id ? 'Sudah jadi kunjungan' : 'Dikelola cabang' }}</span>@endif</td>
        </tr>
    @empty
        <tr><td colspan="6" class="py-8 text-center text-base-content/70">Belum ada booking.</td></tr>
    @endforelse
    </tbody>
</table></div>
<x-pagination :items="$bookings" label="booking" />
@endsection
